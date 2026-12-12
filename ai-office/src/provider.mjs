import { spawn, execFile } from 'node:child_process';
import { stat } from 'node:fs/promises';
import { isAbsolute, join } from 'node:path';
import { promisify } from 'node:util';
import { createInterface } from 'node:readline';

const exec = promisify(execFile);
export const redact = text => String(text ?? '')
  .replace(/\bBearer\s+[^\s"']+/gi, 'Bearer [redacted]')
  .replace(/\b(?:sk-[\w-]{12,}|gh[pousr]_[\w]{12,}|github_pat_[\w_]{12,})\b/g, '[redacted]');

async function windowsDesktopCodex(env, cwd) {
  const systemRoot = process.env.SystemRoot;
  if (!systemRoot) return undefined;
  const powershell = join(systemRoot, 'System32', 'WindowsPowerShell', 'v1.0', 'powershell.exe');
  const script = [
    '[Console]::OutputEncoding = [System.Text.Encoding]::UTF8;',
    'Get-AppxPackage -Name OpenAI.Codex | Sort-Object Version -Descending |',
    'Select-Object -First 1 -ExpandProperty InstallLocation'
  ].join(' ');
  try {
    const { stdout } = await exec(powershell, ['-NoProfile', '-NonInteractive', '-Command', script], {
      cwd, env, windowsHide: true, timeout: 8000, maxBuffer: 8_192
    });
    const installed = stdout.trim();
    if (!isAbsolute(installed)) return undefined;
    const path = join(installed, 'app', 'resources', 'codex.exe');
    return (await stat(path)).isFile() ? path : undefined;
  } catch {
    return undefined;
  }
}

export function createCodex({ binary, workdir, timeout = 120_000 }) {
  // Use only the local CLI's existing ChatGPT login. Keep API keys out of spawned commands.
  const env = Object.fromEntries(Object.entries(process.env)
    .filter(([name]) => !/^(?:AI_OFFICE_|CANVA_|OPENAI_|CODEX_API_KEY$|CODEX_THREAD_ID$|CODEX_SESSION_ID$)/i.test(name)));
  let executable = binary || 'codex';
  const statusOptions = { cwd: workdir, env, windowsHide: true, timeout: 5000 };
  const probe = () => exec(executable, ['login', 'status'], statusOptions);
  const missing = error => ['ENOENT', 'EACCES', 'EPERM'].includes(error.code);

  async function loginStatus() {
    try {
      return await probe();
    } catch (error) {
      if (process.platform !== 'win32' || binary || !missing(error)) throw error;
      const installed = await windowsDesktopCodex(env, workdir);
      if (!installed || installed === executable) throw error;
      executable = installed;
      return await probe();
    }
  }

  return {
    name: 'Codex CLI',
    async status() {
      try {
        const { stdout, stderr } = await loginStatus();
        const chatgpt = /logged in using chatgpt/i.test(stdout + stderr);
        return { available: chatgpt, message: chatgpt ? 'ChatGPT-Anmeldung erkannt' : 'ChatGPT-Anmeldung erforderlich' };
      } catch (error) {
        if (missing(error)) return { available: false, message: 'Codex-CLI konnte nicht gestartet werden' };
        if (/not logged in/i.test(`${error.stdout ?? ''} ${error.stderr ?? ''}`)) {
          return { available: false, message: 'ChatGPT-Anmeldung erforderlich' };
        }
        return { available: false, message: 'Codex-Anmeldung konnte nicht geprüft werden' };
      }
    },
    async run({ prompt, schema, signal, emit, textOnly = false }) {
      // These switches are verified against the installed CLI. Structured events are the provider contract.
      const args = ['--no-daemon', '--ask-for-approval', 'never', 'exec', '--ignore-user-config', '--ephemeral',
        '--sandbox', 'read-only', '--skip-git-repo-check', '--json', '--color', 'never'];
      if (textOnly) args.push('--disable', 'shell_tool', '--disable', 'view_image', '-c', 'web_search="disabled"');
      if (schema) args.push('--output-schema', schema);
      args.push('-');
      const deadline = AbortSignal.any([signal, AbortSignal.timeout(timeout)]);
      deadline.throwIfAborted();
      emit('provider', 'Codex gestartet', { interface: 'codex exec', sandbox: 'read-only' });
      return new Promise((resolve, reject) => {
        const child = spawn(executable, args, { cwd: workdir, env, signal: deadline, windowsHide: true });
        let last = '';
        let diagnostics = '';
        let failure = '';
        let completed = false;
        let commands = 0;
        let spawnError;
        const lines = createInterface({ input: child.stdout });
        child.stdin.on('error', () => {});
        child.stdin.end(prompt, 'utf8');
        child.stderr.setEncoding('utf8');
        child.stderr.on('data', chunk => { diagnostics = (diagnostics + chunk).slice(-1800); });
        child.on('error', error => { spawnError = error; });
        lines.on('line', line => {
          if (deadline.aborted) return;
          let event;
          try { event = JSON.parse(line); } catch { return; }
          const item = event.item;
          if (event.type === 'thread.started') {
            emit('provider', 'Codex-Sitzung geöffnet', { threadId: event.thread_id });
          } else if (event.type === 'item.completed' && item?.type === 'agent_message' &&
              (!item.phase || item.phase === 'final_answer')) {
            last = (item.text ?? '').slice(0, textOnly ? 110_000 : 8000);
          } else if (event.type === 'item.completed' && item?.type === 'command_execution' && commands++ < 25) {
            emit('terminal', 'Codex-Werkzeugausführung', {
              command: redact(item.command).slice(0, 1200),
              output: redact(item.aggregated_output).slice(0, 3000),
              exitCode: item.exit_code
            });
          } else if (event.type === 'turn.completed') {
            completed = true;
            const usage = event.usage ?? {};
            emit('usage', 'Gemeldeter Tokenverbrauch', {
              input: usage.input_tokens ?? null, output: usage.output_tokens ?? null,
              cached: usage.cached_input_tokens ?? null
            });
          } else if (event.type === 'turn.failed' || event.type === 'error') {
            failure = event.error?.message ?? event.message ?? failure;
          }
        });
        child.on('close', (code, reason) => {
          if (deadline.aborted) return reject(deadline.reason);
          if (spawnError) return reject(spawnError);
          if (code !== 0 || !completed || !last) {
            return reject(new Error(redact(failure || diagnostics || `Codex beendet (${code ?? reason})`).trim()));
          }
          resolve(last);
        });
      });
    }
  };
}
