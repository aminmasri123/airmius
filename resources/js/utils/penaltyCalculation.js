/**
 * Mirrors App\Models\TeamPenaltyRule::calculateAmount() for live UI calculation.
 *
 * Returns a formatted decimal string (e.g. "8.00") when an amount can be calculated,
 * or "" when no rule is selected or required minutes are not yet entered.
 */
export function calculatePenaltyRuleAmount(rule, minutes) {
    if (!rule) return ''

    const baseAmount = Number(rule.amount ?? 0)
    const hasMinutes = minutes !== '' && minutes !== null && minutes !== undefined && !Number.isNaN(Number(minutes))
    const parsedMinutes = hasMinutes ? Math.max(0, Math.trunc(Number(minutes))) : 0

    let amount = 0
    switch (rule.calculation_type) {
        case 'per_minute':
            if (!hasMinutes) return ''
            amount = baseAmount * parsedMinutes
            break
        case 'threshold_fixed':
            if (!hasMinutes) return ''
            amount = parsedMinutes >= Number(rule.threshold_minutes ?? 0) ? baseAmount : 0
            break
        case 'item':
            amount = 0
            break
        default:
            amount = baseAmount
            break
    }

    if (rule.max_amount !== null && rule.max_amount !== undefined && rule.max_amount !== '') {
        const maxAmount = Number(rule.max_amount)
        if (!Number.isNaN(maxAmount) && maxAmount >= 0) {
            amount = Math.min(amount, maxAmount)
        }
    }

    return Math.max(0, Math.round(amount * 100) / 100).toFixed(2)
}
