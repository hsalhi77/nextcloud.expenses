export function exportToCsv(filename, columns, items) {
	const headers = columns.map(c => c.label).join(',')
	const rows = items.map(item => {
		return columns.map(column => {
			let value = item[column.key]
			if (column.formatter) {
				value = column.formatter(value, item)
			}
			const str = value === null || value === undefined ? '' : String(value)
			return '"' + str.replace(/"/g, '""') + '"'
		}).join(',')
	})
	const csv = [headers, ...rows].join('\n')
	const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' })
	const link = document.createElement('a')
	link.href = URL.createObjectURL(blob)
	link.download = filename
	link.click()
	URL.revokeObjectURL(link.href)
}
