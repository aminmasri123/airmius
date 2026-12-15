const labels = {
    de: {
        comments: { one: 'Kommentar', other: 'Kommentare' },
        likes: { one: 'Like', other: 'Likes' },
        helpful: { other: 'hilfreich' },
    },
    en: {
        comments: { one: 'comment', other: 'comments' },
        likes: { one: 'like', other: 'likes' },
        helpful: { other: 'helpful' },
    },
    fr: {
        comments: { one: 'commentaire', other: 'commentaires' },
        likes: { other: 'J’aime' },
        helpful: { one: 'vote utile', other: 'votes utiles' },
    },
    ar: {
        comments: { zero: 'لا تعليقات', one: 'تعليق واحد', two: 'تعليقان', few: 'تعليقات', many: 'تعليقًا', other: 'تعليق' },
        likes: { zero: 'لا إعجابات', one: 'إعجاب واحد', two: 'إعجابان', few: 'إعجابات', many: 'إعجابًا', other: 'إعجاب' },
        helpful: { other: 'مفيد' },
    },
}

const formatters = new Map()

export function postCount(locale, type, value) {
    const language = String(locale).split(/[-_]/)[0].toLowerCase()
    const key = Object.hasOwn(labels, language) ? language : 'de'
    if (!formatters.has(key)) {
        formatters.set(key, {
            plural: new Intl.PluralRules(key),
            number: new Intl.NumberFormat(key === 'ar' ? 'ar-EG' : key),
        })
    }

    const { plural, number } = formatters.get(key)
    const count = Number(value) || 0
    const category = plural.select(count)
    const forms = labels[key][type]
    // The Arabic zero, singular and dual phrases already express the quantity.
    if (key === 'ar' && type !== 'helpful' && ['zero', 'one', 'two'].includes(category)) return forms[category]
    return number.format(count) + ' ' + (forms[category] || forms.other)
}
