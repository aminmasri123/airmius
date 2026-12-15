// Run from the repository root with Node 22+ and PHP_BINARY pointing at the CLI.
import assert from 'node:assert/strict'
import { randomBytes } from 'node:crypto'
import { once } from 'node:events'
import { existsSync } from 'node:fs'
import { createServer } from 'node:net'
import { spawn } from 'node:child_process'
import { createInterface } from 'node:readline'
import { setTimeout as sleep } from 'node:timers/promises'

const host = '127.0.0.1'
assert.ok(!existsSync('bootstrap/cache/config.php'), 'Run with uncached local configuration')
assert.ok(!existsSync('.env') && !existsSync('.env.testing'), 'Use an isolated checkout without environment files')
const probe = createServer().listen(0, host)
await once(probe, 'listening')
const port = String(probe.address().port)
await new Promise(resolve => probe.close(resolve))
const key = randomBytes(12).toString('hex')
const env = {
    ...process.env, APP_ENV: 'testing', APP_DEBUG: 'false', DB_CONNECTION: 'sqlite',
    DB_DATABASE: ':memory:', DB_URL: '', CACHE_STORE: 'array', SESSION_DRIVER: 'array',
    MAIL_MAILER: 'array', QUEUE_CONNECTION: 'sync', FILESYSTEM_DISK: 'local',
    APP_KEY: 'base64:' + randomBytes(32).toString('base64'), TEST_TOKEN: 'socket-' + key,
    AIRMIUS_QA_REALTIME: 'loopback', BROADCAST_CONNECTION: 'reverb',
    REVERB_APP_ID: '602', REVERB_APP_KEY: key, REVERB_APP_SECRET: randomBytes(24).toString('hex'),
    REVERB_HOST: host, REVERB_SCHEME: 'http', REVERB_PORT: port, REVERB_SERVER_PORT: port,
    REVERB_SERVER_HOST: host, REVERB_SERVER_PATH: '', REVERB_SCALING_ENABLED: 'false',
}
const php = process.env.PHP_BINARY || 'php'
const service = spawn(php, ['artisan', 'reverb:start', '--host=' + host, '--port=' + port, '--no-interaction'], {
    env, windowsHide: true, stdio: ['ignore', 'inherit', 'inherit'],
})
let socket, tests
const subscribed = new Set()
const events = []
const until = async (check, label) => {
    for (let i = 0; i < 250; i++) {
        if (check()) return
        await sleep(20)
    }
    throw new Error('Timed out waiting for ' + label)
}
const alarm = setTimeout(() => {
    tests?.kill()
    service.kill()
    socket?.close()
    process.exitCode = 1
}, 120000)

try {
    let socketId
    for (let i = 0; i < 80 && !socketId; i++) {
        assert.equal(service.exitCode, null, 'Reverb exited before the handshake')
        socket = new WebSocket('ws://' + host + ':' + port + '/app/' + key + '?protocol=7&client=js&version=8.5.0')
        socketId = await new Promise(resolve => {
            socket.onerror = () => resolve(null)
            socket.onmessage = ({ data }) => resolve(JSON.parse(JSON.parse(data).data).socket_id)
        })
        if (!socketId) await sleep(125)
    }
    assert.ok(socketId, 'Local Reverb did not start')
    socket.onmessage = ({ data }) => {
        const frame = JSON.parse(data)
        if (frame.event === 'pusher:ping') socket.send(JSON.stringify({ event: 'pusher:pong', data: {} }))
        else if (frame.event === 'pusher_internal:subscription_succeeded') subscribed.add(frame.channel)
        else events.push(frame)
    }
    tests = spawn(php, ['-d', 'memory_limit=1024M', 'vendor/bin/phpunit', '--do-not-cache-result', 'tests/Integration/RealtimeDeliveryTest.php'], {
        env: { ...env, AIRMIUS_QA_SOCKET: socketId }, windowsHide: true, stdio: ['pipe', 'pipe', 'inherit'],
    })
    let phases = 0
    const finished = once(tests, 'exit')
    for await (const line of createInterface({ input: tests.stdout, crlfDelay: Infinity })) {
        if (!line.startsWith('QA ')) {
            console.log(line)
            continue
        }
        const { subscribe, phase } = JSON.parse(line.slice(3))
        if (subscribe) {
            for (const [channel, auth] of Object.entries(subscribe)) {
                socket.send(JSON.stringify({ event: 'pusher:subscribe', data: { channel, auth } }))
            }
            await until(() => subscribed.size === Object.keys(subscribe).length, 'subscriptions')
            assert.deepEqual(subscribed, new Set(Object.keys(subscribe)))
        } else {
            const before = phase === 'before'
            const marker = before ? 'notification.created' : 'user.status.updated'
            await until(() => events.some(frame => frame.event === marker), marker)
            const names = events.map(frame => frame.event).sort()
            console.log(phase, names.join(', '))
            if (before) {
                for (const type of ['chat.typing', 'message.sent', 'message.deleted', 'message.reaction.updated',
                    'message.receipts.updated', 'chat.conversation.updated', 'event.updated',
                    'user.status.updated', 'notification.created']) {
                    assert.ok(names.includes(type), 'Missing ' + type)
                }
                for (const channel of subscribed) assert.ok(events.some(frame => frame.channel === channel), channel)
                const first = events.find(frame => frame.event === 'message.sent')
                const body = typeof first.data === 'string' ? JSON.parse(first.data) : first.data
                assert.equal(body.message.message, 'first')
                assert.match(first.channel, /^private-chat\.conversation\.\d+\.user\.\d+$/)
            } else {
                assert.deepEqual(names.filter(n => n !== 'event.updated'), ['user.status.updated'])
            }
            for (const frame of events.filter(f => ['event.updated', 'chat.conversation.updated'].includes(f.event))) {
                const payload = typeof frame.data === 'string' ? JSON.parse(frame.data) : frame.data
                assert.deepEqual(Object.keys(payload), [], 'Only a refresh signal may be shared')
            }
            phases++
            events.length = 0
        }
        tests.stdin.write('ok\n')
    }
    assert.equal((await finished)[0], 0)
    assert.equal(phases, 2)
    console.log('Private channels checked before and after membership changes')
} finally {
    clearTimeout(alarm)
    socket?.close()
    for (const child of [tests, service]) {
        if (child?.pid && child.exitCode === null && child.signalCode === null) child.kill()
    }
}
