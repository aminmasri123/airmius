import { readFile } from 'node:fs/promises'
import { setTimeout as sleep } from 'node:timers/promises'

const [target, tokenFile, countText, profile = 'mixed'] = process.argv.slice(2)
const count = Number(countText)
if (!target || !tokenFile || ![5, 10, 20].includes(count) || !['mixed', 'long'].includes(profile)) {
    throw new Error('Usage: node scripts/measure-training-ai-capacity.mjs HTTPS_STAGING_ORIGIN TOKEN_FILE 5|10|20 [mixed|long]')
}

const origin = new URL(target)
if (origin.protocol !== 'https:' || origin.hostname === 'airmius.com' || origin.hostname === 'www.airmius.com'
    || origin.username || origin.password || origin.pathname !== '/' || origin.search || origin.hash) {
    throw new Error('Use an isolated HTTPS staging origin with no URL credentials or parameters.')
}

const tokens = (await readFile(tokenFile, 'utf8')).split(/\r?\n/).map(line => line.trim()).filter(Boolean)
if (new Set(tokens).size < count) throw new Error('Use one token per separate staging test account.')
const testTokens = [...new Set(tokens)].slice(0, count)

async function request(path, token, body) {
    const response = await fetch(new URL(path, origin), {
        method: body ? 'POST' : 'GET',
        headers: { Authorization: 'Bearer ' + token, Accept: 'application/json', 'Content-Type': 'application/json' },
        body: body ? JSON.stringify(body) : undefined,
        signal: AbortSignal.timeout(20_000),
        redirect: 'error',
    })
    if (!response.ok) throw new Error('HTTP ' + response.status)
    return response.json()
}

async function generate(token, index) {
    const short = profile === 'mixed' && index % 2 === 0
    const type = short ? 'short' : 'long'
    const submittedAt = Date.now()
    const expected = short ? 6 : 60
    let startMs = null
    try {
        let job = await request('/api/v1/training/ai/plans/preview', token, {
            title: 'Capacity test', goal: short ? 'Lockere Laufgrundlage' : 'Lauftechnik und Grundlagenausdauer aufbauen',
            sport_type: 'laufen', level: 'intermediate', phase: short ? 'base' : 'build',
            weeks: short ? 2 : 12, sessions_per_week: short ? 3 : 5, duration_minutes: 35,
            allow_profile_estimate: true, async: true,
        })
        if (!job.id) throw new Error('No job ID')
        const id = job.id
        while (Date.now() - submittedAt < 45 * 60_000) {
            if (startMs === null && ['running', 'completed'].includes(job.status)) startMs = Date.now() - submittedAt
            if (job.status === 'completed') {
                return { type, startMs, totalMs: Date.now() - submittedAt,
                    outcome: job.plan?.items?.length === expected ? 'completed' : 'wrong-size' }
            }
            if (job.status === 'failed') return { type, startMs, outcome: 'failed' }
            await sleep(5_000)
            job = await request('/api/v1/training/ai/generations/' + encodeURIComponent(id), token)
        }
        return { type, startMs, outcome: 'observation-timeout' }
    } catch (error) {
        return { type, startMs, outcome: /^HTTP \d+$/.test(error.message) ? error.message : 'request-error' }
    }
}

const results = await Promise.all(testTokens.map(generate))
const summary = Object.fromEntries(['short', 'long'].map(type => {
    const group = results.filter(result => result.type === type)
    const completed = group.filter(result => result.outcome === 'completed')
    return [type, {
        submitted: group.length,
        completed: completed.length,
        finishedUnder60Seconds: completed.filter(result => result.totalMs < 60_000).length,
        completedAndStartedUnder60Seconds: completed.filter(result => result.startMs < 60_000).length,
        outcomes: group,
    }]
}))
const completedWithinStartTarget = results.filter(result =>
    result.outcome === 'completed' && result.startMs !== null && result.startMs <= 30_000).length
console.log(JSON.stringify({ count, profile, completedWithinStartTarget, summary }, null, 2))
