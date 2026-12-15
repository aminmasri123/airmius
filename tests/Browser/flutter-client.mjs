import { execFile } from 'node:child_process'
import { join, resolve } from 'node:path'
import { promisify } from 'node:util'

const runFile = promisify(execFile)
const flutter = process.env.FLUTTER_ROOT
export const state = resolve('tmp/browser-qa')
const app = resolve('mobile/airmius_mobile')

export const withFlutter = process.env.AIRMIUS_QA_FLUTTER_BRIDGE === '1'

export async function useApp(baseURL, id, phase, journey = 'nutrition', account = 'sportler@airmius.test') {
    if (!flutter || !withFlutter || !/^http:\/\/127\.0\.0\.1:[0-9]+$/.test(baseURL)) {
        throw new Error('Requires the local browser fixture, AIRMIUS_QA_FLUTTER_BRIDGE=1 and FLUTTER_ROOT')
    }
    // Use the preinstalled SDK without invoking a shell or downloading packages.
    const cache = join(flutter, 'bin', 'cache')
    const dart = join(cache, 'dart-sdk', 'bin', process.platform === 'win32' ? 'dart.exe' : 'dart')
    const { stdout } = await runFile(dart, [
        join(cache, 'flutter_tools.snapshot'), 'test', '--no-pub', '--reporter', 'expanded',
        'test_qa/'+journey+'_bridge_test.dart',
    ], {
        cwd: app, windowsHide: true, timeout: 85000,
        env: {
            ...process.env, FLUTTER_SUPPRESS_ANALYTICS: 'true', APPDATA: state,
            QA_BRIDGE_DIR: state, QA_BRIDGE_URL: baseURL, QA_BRIDGE_ID: id, QA_BRIDGE_PHASE: phase, QA_BRIDGE_ACCOUNT: account,
        },
    })
    return stdout.match(/AIRMIUS_QA_LOG_ID=(\d+)/)?.[1]
}
