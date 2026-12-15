import { once } from 'node:events'
import { createServer, request } from 'node:http'
import { createServer as reserve } from 'node:net'

// Share a single loopback origin so sessions, cookies and CSRF behave like the normal QA server.
export async function serveCapacityPair(address, startWorker) {
    const host = '127.0.0.1'
    const workers = []
    const proxy = createServer((incoming, outgoing) => {
        if (incoming.headers.host !== address || !incoming.url.startsWith('/')) {
            outgoing.writeHead(400).end()
            return
        }
        const peer = incoming.method === 'POST' && incoming.headers['x-qa-lane'] === 'b'
        const upstream = request({
            host, port: workers[peer ? 1 : 0].port, method: incoming.method,
            path: incoming.url, headers: incoming.headers, agent: false,
        }, response => {
            outgoing.writeHead(response.statusCode, response.headers)
            response.pipe(outgoing)
        })
        upstream.on('error', () => {
            if (!outgoing.headersSent) outgoing.writeHead(502)
            outgoing.end()
        })
        incoming.pipe(upstream)
    })
    let stopping = false
    const shutdown = () => {
        if (stopping) return
        stopping = true
        proxy.close()
        for (const { child } of workers) child.kill()
    }
    process.once('SIGINT', shutdown)
    process.once('SIGTERM', shutdown)
    try {
        const sockets = [reserve(), reserve()]
        try {
            for (const socket of sockets) {
                socket.listen(0, host)
                await once(socket, 'listening')
            }
            for (const socket of sockets) {
                const { port } = socket.address()
                socket.close()
                await once(socket, 'close')
                const child = startWorker(host + ':' + port)
                workers.push({ port, child })
                child.once('exit', shutdown)
                await once(child, 'spawn')
            }
        } finally {
            for (const socket of sockets) if (socket.listening) socket.close()
        }
        if (!stopping) {
            proxy.listen(Number(address.split(':')[1]), host)
            await once(proxy, 'listening')
        }
    } catch (error) {
        shutdown()
        throw error
    }
}
