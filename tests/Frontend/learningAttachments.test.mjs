import test from 'node:test'
import assert from 'node:assert/strict'
import {
    attachmentCaption,
    attachmentDisplayName,
    attachmentExtension,
    attachmentKind,
    defaultAttachmentTitle,
    isGeneratedUuidFilename,
    normalizeLessonAttachments,
} from '../../resources/js/support/learningAttachments.js'

test('classifies images, pdfs, audio, video and documents by mime type or extension', () => {
    assert.equal(attachmentKind({ url: '/storage/d7c80a04-b89c-4ab3-b8c7-6d773410845d.webp' }), 'image')
    assert.equal(attachmentKind({ url: 'https://example.test/file', mime_type: 'image/png' }), 'image')
    assert.equal(attachmentKind({ url: 'https://example.test/plan.pdf?v=1' }), 'pdf')
    assert.equal(attachmentKind({ url: 'https://example.test/voice.mp3' }), 'audio')
    assert.equal(attachmentKind({ url: 'https://example.test/drill.mp4' }), 'video')
    assert.equal(attachmentKind({ url: 'https://example.test/sheet.xlsx' }), 'document')
    assert.equal(attachmentExtension({ url: 'https://example.test/plan.pdf?token=abc' }), 'PDF')
})

test('hides generated uuid filenames and preserves human-readable titles', () => {
    const uuidName = 'd7c80a04-b89c-4ab3-b8c7-6d773410845d.webp'
    assert.equal(isGeneratedUuidFilename(uuidName), true)
    assert.equal(isGeneratedUuidFilename('Trainingsplan Woche 1.pdf'), false)

    assert.equal(attachmentCaption({ name: uuidName, url: `/storage/${uuidName}` }), '')
    assert.equal(attachmentCaption({ name: 'Startposition', url: `/storage/${uuidName}` }), 'Startposition')

    assert.equal(
        attachmentDisplayName({ name: 'd7c80a04-b89c-4ab3-b8c7-6d773410845d.pdf', url: '/storage/d7c80a04-b89c-4ab3-b8c7-6d773410845d.pdf' }, 'Material öffnen'),
        'PDF',
    )
    assert.equal(
        attachmentDisplayName({ name: 'Trainingsplan Woche 1', url: '/storage/d7c80a04-b89c-4ab3-b8c7-6d773410845d.pdf' }, 'Material öffnen'),
        'Trainingsplan Woche 1',
    )
    assert.equal(defaultAttachmentTitle('Trainingsplan Woche 1.pdf'), 'Trainingsplan Woche 1')
    assert.equal(defaultAttachmentTitle(uuidName), '')
})

test('normalizes lesson attachments for the studio editor', () => {
    const normalized = normalizeLessonAttachments([
        { name: 'd7c80a04-b89c-4ab3-b8c7-6d773410845d.webp', url: 'https://example.test/d7c80a04-b89c-4ab3-b8c7-6d773410845d.webp' },
        { name: 'Trainingsplan', url: 'https://example.test/plan.pdf', mime_type: 'application/pdf' },
    ])

    assert.deepEqual(normalized, [
        { name: '', url: 'https://example.test/d7c80a04-b89c-4ab3-b8c7-6d773410845d.webp', mime_type: '' },
        { name: 'Trainingsplan', url: 'https://example.test/plan.pdf', mime_type: 'application/pdf' },
    ])
})
