import { getLocale } from '@nextcloud/l10n'

const locale = getLocale().replace(/_/g, '-')

export function formatAmount(value, decimals = 2) {
	// NB: table column formatters are invoked as formatter(value, item), so a
	// non-numeric second argument must never break the call.
	if (typeof decimals !== 'number' || Number.isNaN(decimals)) decimals = 2
	decimals = Math.min(20, Math.max(0, Math.trunc(decimals)))
	const num = Number(value)
	if (!Number.isFinite(num)) {
		return (0).toLocaleString(locale, { minimumFractionDigits: decimals, maximumFractionDigits: decimals })
	}
	return num.toLocaleString(locale, { minimumFractionDigits: decimals, maximumFractionDigits: decimals })
}

export function formatInteger(value) {
	const num = Number(value)
	if (!Number.isFinite(num)) return '0'
	return Math.trunc(num).toLocaleString(locale, { maximumFractionDigits: 0 })
}
