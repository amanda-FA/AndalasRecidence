# Isolated Linux validation only; no application, credentials or database needed.
FROM php:8.3-cli-bookworm@sha256:ab657f49471efd8ec265ce14ee20a855e19aee3f3ed3c55910528dab9fa3ffd8

RUN apt-get update \
    && apt-get install -y --no-install-recommends python3 shellcheck rsync git curl ca-certificates \
    && rm -rf /var/lib/apt/lists/*

# Official release archive, verified against its published SHA-256 checksum.
RUN curl --fail --location --silent --show-error \
      https://github.com/rhysd/actionlint/releases/download/v1.7.12/actionlint_1.7.12_linux_amd64.tar.gz \
      -o /tmp/actionlint.tar.gz \
    && printf '%s  %s\n' 8aca8db96f1b94770f1b0d72b6dddcb1ebb8123cb3712530b08cc387b349a3d8 /tmp/actionlint.tar.gz | sha256sum -c - \
    && tar -xzf /tmp/actionlint.tar.gz -C /usr/local/bin actionlint \
    && rm /tmp/actionlint.tar.gz

ENV PYTHONDONTWRITEBYTECODE=1
ENV GIT_DISCOVERY_ACROSS_FILESYSTEM=1
WORKDIR /workspace
CMD ["bash", "scripts/deployment/tests/validate.sh"]
