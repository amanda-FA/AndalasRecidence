const fs = require('node:fs'); const path = require('node:path');
class Reporter {
  constructor() { this.rows = []; }
  onTestEnd(test, result) {
    const project = test.parent.project().name;
    const number = test.title.match(/KNF07-(\d{3})/)[1];
    this.rows.push({ id: `KNF07-${project.toUpperCase()}-${number}`, project, title: test.title,
      status: result.status === 'passed' ? 'PASS' : result.status === 'skipped' ? 'NOT EXECUTED' : 'FAIL',
      duration_ms: result.duration, error: result.error?.message || null,
      attachments: result.attachments.map(a => ({name:a.name, path:a.path, contentType:a.contentType})) });
  }
  onEnd() {
    const folder = path.resolve(__dirname, '../../../docs/testing/non-functional-security-performance/KNF07_BrowserCompatibility/logs');
    fs.mkdirSync(folder, {recursive:true}); fs.writeFileSync(path.join(folder,'case-results.json'), JSON.stringify(this.rows, null, 2));
  }
}
module.exports = Reporter;
