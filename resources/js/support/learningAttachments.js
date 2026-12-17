const UUID_FILENAME_PATTERN = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}(\.[a-z0-9]{1,10})?$/i

const IMAGE_EXTENSIONS = new Set(['png', 'jpg', 'jpeg', 'webp', 'gif', 'avif'])
const AUDIO_EXTENSIONS = new Set(['mp3', 'wav', 'ogg', 'm4a'])
const VIDEO_EXTENSIONS = new Set(['mp4', 'webm', 'mov', 'm4v', 'mkv', 'avi'])

export const attachmentExtension = (attachment) => {
    const url = String(attachment?.url || '').split(/[?#]/)[0]
    const match = url.match(/\.([a-z0-9]{1,10})$/i)
    if (match) {
        return match[1].toUpperCase()
    }

    const name = String(attachment?.name || '')
    const nameMatch = name.match(/\.([a-z0-9]{1,10})$/i)
    return nameMatch ? nameMatch[1].toUpperCase() : ''
}

export const attachmentKind = (attachment) => {
    const mime = String(attachment?.mime_type || '').toLowerCase()
    if (mime.startsWith('image/')) return 'image'
    if (mime.startsWith('audio/')) return 'audio'
    if (mime.startsWith('video/')) return 'video'
    if (mime === 'application/pdf') return 'pdf'

    const ext = attachmentExtension(attachment).toLowerCase()
    if (IMAGE_EXTENSIONS.has(ext)) return 'image'
    if (AUDIO_EXTENSIONS.has(ext)) return 'audio'
    if (VIDEO_EXTENSIONS.has(ext)) return 'video'
    if (ext === 'pdf') return 'pdf'

    return 'document'
}

export const isGeneratedUuidFilename = (name) => UUID_FILENAME_PATTERN.test(String(name || '').trim())

export const defaultAttachmentTitle = (filename) => {
    const base = String(filename || '').trim().split(/[\\/]/).pop() || ''
    if (!base || isGeneratedUuidFilename(base)) {
        return ''
    }

    const withoutExtension = base.replace(/\.[^/.]+$/, '').trim()
    return withoutExtension || base
}

export const attachmentDisplayName = (attachment, fallbackLabel = 'Material öffnen') => {
    const name = String(attachment?.name || '').trim()
    if (name && !isGeneratedUuidFilename(name)) {
        return name
    }

    const ext = attachmentExtension(attachment)
    if (ext === 'PDF') {
        return 'PDF'
    }

    return fallbackLabel
}

export const attachmentCaption = (attachment) => {
    const name = String(attachment?.name || '').trim()
    if (!name || isGeneratedUuidFilename(name)) {
        return ''
    }

    return name
}

export const normalizeLessonAttachments = (items) => {
    if (!Array.isArray(items)) {
        return []
    }

    return items
        .map((item) => {
            if (typeof item === 'string') {
                const url = item.trim()
                if (!url) return null
                const base = url.split(/[?#]/)[0].split('/').pop() || ''
                return {
                    name: isGeneratedUuidFilename(base) ? '' : defaultAttachmentTitle(base),
                    url,
                    mime_type: '',
                }
            }

            if (!item || typeof item !== 'object') {
                return null
            }

            const url = String(item.url || '').trim()
            if (!url) {
                return null
            }

            const rawName = String(item.name || '').trim()
            return {
                name: isGeneratedUuidFilename(rawName) ? '' : rawName,
                url,
                mime_type: String(item.mime_type || '').trim(),
            }
        })
        .filter(Boolean)
}
