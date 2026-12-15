import assert from 'node:assert/strict'
import test from 'node:test'
import { postCount } from '../../resources/js/Components/Auth/Feed/postCount.mjs'

for (const [locale, comments, likes] of [
    ['de-DE', ['0 Kommentare', '1 Kommentar', '2 Kommentare'], ['0 Likes', '1 Like', '2 Likes']],
    ['en', ['0 comments', '1 comment', '2 comments'], ['0 likes', '1 like', '2 likes']],
    ['fr-FR', ['0 commentaire', '1 commentaire', '2 commentaires'], ['0 J’aime', '1 J’aime', '2 J’aime']],
    ['ar', ['لا تعليقات', 'تعليق واحد', 'تعليقان'], ['لا إعجابات', 'إعجاب واحد', 'إعجابان']],
]) {
    test('feed counters handle zero, one and two in ' + locale, () => {
        const counts = [0, '1', 2]
        assert.deepEqual(counts.map(n => postCount(locale, 'comments', n)), comments)
        assert.deepEqual(counts.map(n => postCount(locale, 'likes', n)), likes)
    })
}

test('Arabic comments use the few, many and other forms', () => {
    assert.equal(postCount('ar_EG', 'comments', 3), '٣ تعليقات')
    assert.equal(postCount('ar', 'comments', 11), '١١ تعليقًا')
    assert.equal(postCount('ar', 'comments', 100), '١٠٠ تعليق')
})

test('helpful votes follow the selected language and missing counts default to zero', () => {
    assert.equal(postCount('en', 'helpful', 1), '1 helpful')
    assert.equal(postCount('fr', 'helpful', 1), '1 vote utile')
    assert.equal(postCount('fr', 'helpful', 2), '2 votes utiles')
    assert.equal(postCount('de', 'helpful', 1), '1 hilfreich')
    assert.equal(postCount('ar', 'helpful', 2), '٢ مفيد')
    assert.equal(postCount('de', 'comments', undefined), '0 Kommentare')
})
