"""Read-only GitHub gate. Never select a PR artifact or a different commit."""

import argparse
import hashlib
import json
import os
import re
import urllib.error
import urllib.parse
import urllib.request
from datetime import datetime, timezone
from pathlib import Path

from payload import extract_artifact, validate_build


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


def require(condition, message):
    if not condition:
        raise RuntimeError(message)


def select_run(workflow, runs, sha, repository):
    matches = [r for r in runs if r.get("head_sha") == sha and r.get("head_branch") == "main"
               and r.get("event") == "push" and r.get("workflow_id") == workflow["id"]
               and r.get("path") == ".github/workflows/ci.yml"
               and r.get("head_repository", {}).get("full_name") == repository]
    require(matches, "No matching main push run of ci.yml for this SHA.")
    run = max(matches, key=lambda r: (r["id"], r.get("run_attempt", 1)))
    require(run.get("status") == "completed" and run.get("conclusion") == "success",
            f'The latest matching CI run {run["id"]} is not completed successfully '
            f'(status={run.get("status")}, conclusion={run.get("conclusion")}). '
            'Wait for this exact main push commit to pass CI before a new delivery dispatch.')
    return run


def select_artifact(artifacts, sha):
    matches = [a for a in artifacts if a.get("name") == "vite-build-" + sha]
    require(len(matches) == 1, "Exactly one matching Vite artifact is required.")
    artifact = matches[0]
    require(not artifact.get("expired"), "The CI artifact has expired.")
    require(datetime.fromisoformat(artifact["expires_at"].replace("Z", "+00:00")) > datetime.now(timezone.utc),
            "The CI artifact has expired.")
    require(re.fullmatch(r"sha256:[0-9a-f]{64}", artifact.get("digest", "")),
            "The CI artifact has no usable SHA-256 digest.")
    return artifact


def dispatch_configuration(dispatch, sha, environment, now=None):
    require(dispatch.get("head_sha") == sha and dispatch.get("head_branch") == "main"
            and dispatch.get("event") == "workflow_dispatch" and dispatch.get("path") == ".github/workflows/deploy.yml",
            "Quota confirmation must belong to this manual main dispatch.")
    require(environment.get("INPUT_QUOTA_CONFIRMED") == "true", "Confirm freshly checked account quotas in Run workflow.")
    free = environment.get("INPUT_ACCOUNT_FREE_BYTES", "")
    inodes = environment.get("INPUT_ACCOUNT_FREE_INODES", "")
    php = environment.get("INPUT_WEB_PHP_VERSION", "")
    require(re.fullmatch(r"[1-9][0-9]{0,14}", free) and re.fullmatch(r"[1-9][0-9]{0,14}", inodes),
            "Account bytes/inodes must be positive integers without separators.")
    require(php in ("8.2", "8.3"), "Explicitly confirm the website PHP version, not only its CLI version.")
    timestamp = int(datetime.fromisoformat(dispatch["created_at"].replace("Z", "+00:00")).timestamp())
    age = (now or datetime.now(timezone.utc).timestamp()) - timestamp
    require(0 <= age <= 900, "Dispatch quota confirmation is older than 15 minutes; check quotas and dispatch again.")
    return {"account_free_bytes": free, "account_free_inodes": inodes,
            "quota_checked_at": str(timestamp), "web_php_version": php}


def require_protected_environment(environment, policies):
    rule = environment.get("deployment_branch_policy") or {}
    require(rule.get("custom_branch_policies") is True and rule.get("protected_branches") is False,
            "Owner must restrict the production environment to the main branch explicitly.")
    require(len(policies) == 1 and policies[0].get("name") == "main" and policies[0].get("type") in (None, "branch"),
            "The production environment must allow only the main branch, without tags or wildcard rules.")
    # GitHub's documented REST response can omit type. Do not infer its value.
    # The owner must verify the branch (not tag) rule in Settings before dispatch.
    if policies[0].get("type") is None:
        print("Environment API does not report rule type; owner verification of the main BRANCH rule is required.")


class GitHub:
    def __init__(self, repository, token):
        self.base = "https://api.github.com/repos/" + repository
        self.headers = {"Authorization": "Bearer " + token, "Accept": "application/vnd.github+json",
                        "X-GitHub-Api-Version": "2026-03-10", "User-Agent": "Andalas-Delivery"}

    def get(self, path):
        with urllib.request.urlopen(urllib.request.Request(self.base + path, headers=self.headers), timeout=30) as response:
            return json.load(response)

    def pages(self, path, key):
        result = []
        for page in range(1, 101):
            separator = "&" if "?" in path else "?"
            rows = self.get(path + separator + f"per_page=100&page={page}")[key]
            result.extend(rows)
            if len(rows) < 100:
                return result
        raise RuntimeError("GitHub pagination limit exceeded; refusing an incomplete search.")

    def archive(self, artifact):
        request = urllib.request.Request(self.base + f'/actions/artifacts/{artifact["id"]}/zip', headers=self.headers)
        try:
            urllib.request.build_opener(NoRedirect()).open(request, timeout=30)
        except urllib.error.HTTPError as response:
            require(response.code == 302, "Artifact download was not available.")
            location = response.headers.get("Location", "")
        else:
            raise RuntimeError("Expected an authenticated artifact download redirect.")
        parsed = urllib.parse.urlsplit(location)
        require(parsed.scheme == "https" and parsed.hostname and not parsed.username and not parsed.password,
                "Unsafe artifact redirect.")
        # Deliberately start a NEW request without the GitHub Authorization header.
        data = bytearray()
        with urllib.request.build_opener(NoRedirect()).open(location, timeout=60) as response:
            while chunk := response.read(1024 * 1024):
                data.extend(chunk)
                require(len(data) <= 256 * 1024 * 1024, "Artifact exceeds the download size limit.")
        require("sha256:" + hashlib.sha256(data).hexdigest() == artifact["digest"], "Artifact digest mismatch.")
        return bytes(data)


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--download", type=Path)
    parser.add_argument("--run-id", type=int)
    parser.add_argument("--operation", choices=["delivery", "diagnostics", "recovery"], default="delivery")
    args = parser.parse_args()
    sha = os.environ.get("GITHUB_SHA", "")
    repository = os.environ.get("GITHUB_REPOSITORY", "")
    require(os.environ.get("GITHUB_REF") == "refs/heads/main", "Delivery must run from main.")
    require(os.environ.get("GITHUB_EVENT_NAME") == "workflow_dispatch", "Delivery must be manually dispatched.")
    require(re.fullmatch(r"[0-9a-f]{40}", sha), "Invalid deployment SHA.")
    require(re.fullmatch(r"[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+", repository), "Invalid repository.")
    require(os.environ.get("GH_TOKEN"), "A read-only GitHub token is required.")
    client = GitHub(repository, os.environ["GH_TOKEN"])
    require(client.get("/git/ref/heads/main")["object"]["sha"] == sha,
            "main has moved; dispatch again for its current commit.")
    require_protected_environment(client.get("/environments/production"),
                                  client.pages("/environments/production/deployment-branch-policies", "branch_policies"))
    if args.operation != "delivery":
        dispatch_id = os.environ.get("GITHUB_RUN_ID", "")
        require(re.fullmatch(r"[0-9]+", dispatch_id), "Invalid manual dispatch identity.")
        dispatch = client.get("/actions/runs/" + dispatch_id)
        require(dispatch.get("id") == int(dispatch_id) and dispatch.get("head_sha") == sha
                and dispatch.get("head_branch") == "main" and dispatch.get("event") == "workflow_dispatch"
                and dispatch.get("path") == ".github/workflows/deploy.yml", "Operation must belong to this manual main dispatch.")
        php = os.environ.get("INPUT_WEB_PHP_VERSION", "")
        require(php in ("8.2", "8.3"), "Confirm the website PHP version for this operation.")
        configuration = ({"web_php_version": php} if args.operation == "diagnostics"
                         else dispatch_configuration(dispatch, sha, os.environ))
        if os.environ.get("GITHUB_OUTPUT"):
            with open(os.environ["GITHUB_OUTPUT"], "a", encoding="utf-8") as output:
                for name, value in configuration.items():
                    output.write(f"{name}={value}\n")
        print(f'Manual {args.operation} request verified on main; no CI artifact or application payload downloaded.')
        return
    workflow = client.get("/actions/workflows/ci.yml")
    require(workflow.get("path") == ".github/workflows/ci.yml", "Unexpected CI workflow.")
    runs = client.pages("/actions/workflows/ci.yml/runs?branch=main&event=push&head_sha=" + sha, "workflow_runs")
    run = select_run(workflow, runs, sha, repository)
    if args.run_id is not None:
        require(run["id"] == args.run_id, "The selected CI run changed; dispatch again.")
    configuration = {}
    if args.download:
        dispatch_id = os.environ.get("GITHUB_RUN_ID", "")
        require(re.fullmatch(r"[0-9]+", dispatch_id), "Invalid manual dispatch identity.")
        dispatch = client.get("/actions/runs/" + dispatch_id)
        require(dispatch.get("id") == int(dispatch_id), "Unexpected manual dispatch record.")
        configuration = dispatch_configuration(dispatch, sha, os.environ)
        artifact = select_artifact(client.pages(f'/actions/runs/{run["id"]}/artifacts', "artifacts"), sha)
        extract_artifact(client.archive(artifact), args.download)
        validate_build(args.download)
    if os.environ.get("GITHUB_OUTPUT"):
        with open(os.environ["GITHUB_OUTPUT"], "a", encoding="utf-8") as output:
            output.write(f'ci_run_id={run["id"]}\n')
            for name, value in configuration.items():
                output.write(f"{name}={value}\n")
    print(f'CI verified: commit {sha}, run {run["id"]}; main push, ci.yml, success.')


if __name__ == "__main__":
    try:
        main()
    except (RuntimeError, KeyError, ValueError, OSError, urllib.error.URLError) as error:
        # Do not print authenticated requests, signed download URLs or response bodies.
        if isinstance(error, RuntimeError):
            print("Delivery blocked:", error)
        else:
            print("Delivery blocked: GitHub API, artifact or environment could not be verified.")
        raise SystemExit(1)
