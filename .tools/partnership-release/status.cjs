const cp = require('node:child_process');
const raw = cp.execFileSync('git', ['credential', 'fill'], {
  input: 'protocol=https\nhost=github.com\n\n', encoding: 'utf8',
});
const fields = Object.fromEntries(raw.trim().split('\n').map(line => {
  const index = line.indexOf('=');
  return [line.slice(0, index), line.slice(index + 1)];
}));
async function api(path) {
  const response = await fetch('https://api.github.com/repos/aminmasri123/airmius/' + path, {
    headers: { Authorization: 'Bearer ' + fields.password, Accept: 'application/vnd.github+json' },
  });
  if (!response.ok) throw new Error('GitHub HTTP ' + response.status);
  return response.json();
}
(async () => {
  const sha = process.argv[2];
  const data = await api('actions/workflows/hostinger-deploy.yml/runs?per_page=10');
  const run = data.workflow_runs.find(run => run.head_sha === sha);
  if (!run) return console.log(JSON.stringify({ state: 'not_started', sha }));
  const jobs = await api('actions/runs/' + run.id + '/jobs');
  console.log(JSON.stringify({ id: run.id, sha: run.head_sha, status: run.status, conclusion: run.conclusion, url: run.html_url,
    jobs: jobs.jobs.map(job => ({ id: job.id, status: job.status, conclusion: job.conclusion, steps: job.steps.map(step => ({ name: step.name, status: step.status, conclusion: step.conclusion })) })) }));
})().catch(error => { console.error(error.message); process.exitCode = 1; });
