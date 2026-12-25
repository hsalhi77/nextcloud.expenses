<template>
	<div class="exp-view">
		<header class="exp-view__header">
			<h1>{{ t('expenses', 'Invoices') }}</h1>
			<div class="exp-view__actions">
				<NcButton type="primary" @click="openAdd">
					<template #icon>
						<PlusIcon :size="16" />
					</template>
					{{ t('expenses', 'Add Invoice') }}
				</NcButton>
				<NcButton type="secondary" @click="openUpload">
					{{ t('expenses', 'Upload Invoice') }}
				</NcButton>
			<NcButton type="secondary" @click="filtersVisible = !filtersVisible">
				<template #icon>
					<FilterIcon :size="16" />
				</template>
				{{ t('expenses', 'Filters') }}
			</NcButton>
			<NcButton type="secondary" @click="exportCsv">
				<template #icon>
					<DownloadIcon :size="16" />
				</template>
				{{ t('expenses', 'Export CSV') }}
			</NcButton>
		</div>
		</header>

		<div v-if="filtersVisible" class="exp-invoices__filters">
			<div class="exp-invoices__filter-fields">
				<div class="exp-invoices__filter-field">
					<label>{{ t('expenses', 'Project') }}</label>
					<NcSelect
						v-model="filters.projectId"
						:options="projectOptions"
						label="name"
						:reduce="p => p.id"
						:placeholder="t('expenses', 'All projects')" />
				</div>
				<div class="exp-invoices__filter-field">
					<label>{{ t('expenses', 'Period') }}</label>
					<NcSelect
						v-model="filters.periodId"
						:options="periodOptions"
						label="name"
						:reduce="p => p.id"
						:placeholder="t('expenses', 'All periods')" />
				</div>
				<div class="exp-invoices__filter-field">
					<label>{{ t('expenses', 'Invoice Date From') }}</label>
					<NcTextField v-model="filters.invoiceDateFrom" type="date" :show-trailing-button="false" />
				</div>
				<div class="exp-invoices__filter-field">
					<label>{{ t('expenses', 'Invoice Date To') }}</label>
					<NcTextField v-model="filters.invoiceDateTo" type="date" :show-trailing-button="false" />
				</div>
				<div class="exp-invoices__filter-field">
					<label>{{ t('expenses', 'Payment Mode') }}</label>
					<NcSelect
						v-model="filters.paymentMode"
						:options="paymentModeOptions"
						label="label"
						:reduce="m => m.value"
						:placeholder="t('expenses', 'All payment modes')" />
				</div>
			</div>
			<div class="exp-invoices__filter-actions">
				<NcButton type="secondary" @click="clearFilters">
					{{ t('expenses', 'Clear') }}
				</NcButton>
			</div>
		</div>

		<div v-if="invoicesStore.loading" class="exp-view__loading">
			<NcLoadingIcon :size="32" />
		</div>

		<EntityTable v-else
			:columns="columns"
			:items="filteredItems"
			:actions="actions"
			:page-size-options="[10, 20, 50, 100]"
			:empty-text="t('expenses', 'No invoices')"
			@row-click="openDetail"
			@action="onAction" />

		<div v-if="!invoicesStore.loading" class="exp-invoices__footer">
			<div class="exp-invoices__footer-row">
				<span class="exp-invoices__footer-label">{{ t('expenses', 'Count') }}</span>
				<span class="exp-invoices__footer-value">{{ formatInteger(totals.count) }}</span>
			</div>
			<div class="exp-invoices__footer-row">
				<span class="exp-invoices__footer-label">{{ t('expenses', 'Net Amount') }}</span>
				<span class="exp-invoices__footer-value">{{ formatAmount(totals.amount) }}</span>
			</div>
			<div class="exp-invoices__footer-row">
				<span class="exp-invoices__footer-label">{{ t('expenses', 'VAT / Tax') }}</span>
				<span class="exp-invoices__footer-value">{{ formatAmount(totals.vat) }}</span>
			</div>
			<div class="exp-invoices__footer-row">
				<span class="exp-invoices__footer-label">{{ t('expenses', 'Total Amount') }}</span>
				<span class="exp-invoices__footer-value">{{ formatAmount(totals.total) }}</span>
			</div>
		</div>
	</div>
</template>

<script>
import { NcButton, NcLoadingIcon, NcSelect, NcTextField } from '@nextcloud/vue'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import FilterIcon from 'vue-material-design-icons/Filter.vue'
import DownloadIcon from 'vue-material-design-icons/Download.vue'
import EntityTable from '../components/EntityTable.vue'
import { useInvoicesStore, usePeriodsStore, useProjectsStore, useUiStore } from '../stores/index.js'
import { translate as t } from '@nextcloud/l10n'
import { formatDate } from '../utils/date.js'
import { formatAmount, formatInteger } from '../utils/number.js'
import { exportToCsv } from '../utils/export.js'

const MAX_VENDOR_LENGTH = 36

function truncateVendor(value) {
	if (value === null || value === undefined || value === '') return ''
	const str = String(value)
	return str.length > MAX_VENDOR_LENGTH ? `${str.slice(0, MAX_VENDOR_LENGTH)}…` : str
}

export default {
	name: 'Invoices',
	components: {
		NcButton,
		NcLoadingIcon,
		NcSelect,
		NcTextField,
		PlusIcon,
		FilterIcon,
		DownloadIcon,
		EntityTable,
	},
	setup() {
		const invoicesStore = useInvoicesStore()
		const projectsStore = useProjectsStore()
		const periodsStore = usePeriodsStore()
		const ui = useUiStore()
		return { invoicesStore, projectsStore, periodsStore, ui, t, formatAmount, formatInteger }
	},
	data() {
		return {
			actions: [
				{ name: 'edit', label: t('expenses', 'Edit') },
				{ name: 'ocr', label: t('expenses', 'Re-run OCR') },
				{ name: 'delete', label: t('expenses', 'Delete') },
			],
			filtersVisible: false,
			filters: {
				projectId: null,
				periodId: null,
				invoiceDateFrom: '',
				invoiceDateTo: '',
				paymentMode: null,
			},
		}
	},
	watch: {
		'filters.projectId'() {
			if (this.filters.periodId && !this.periodOptions.find(p => p.id === this.filters.periodId)) {
				this.filters.periodId = null
			}
		},
	},
	computed: {
		columns() {
			return [
				{ key: 'id', label: t('expenses', 'ID'), width: '80px' },
				{ key: 'invoiceDate', label: t('expenses', 'Date'), width: '120px', formatter: formatDate },
				{ key: 'projectName', label: t('expenses', 'Project') },
				{ key: 'periodName', label: t('expenses', 'Period') },
				{ key: 'invoiceNumber', label: t('expenses', 'Invoice #') },
				{ key: 'vendor', label: t('expenses', 'Vendor'), formatter: truncateVendor },
				{ key: 'description', label: t('expenses', 'Description') },
				{ key: 'amount', label: t('expenses', 'Net Amount'), width: '100px', formatter: formatAmount },
				{ key: 'vat', label: t('expenses', 'VAT / Tax'), width: '80px', formatter: formatAmount },
				{ key: 'total', label: t('expenses', 'Total Amount'), width: '100px', formatter: formatAmount },
				{ key: 'currency', label: t('expenses', 'Currency'), width: '80px' },
				{ key: 'paymentMode', label: t('expenses', 'Payment Mode'), width: '120px' },
				{ key: 'ocrStatus', label: t('expenses', 'OCR'), width: '80px' },
			]
		},
		projectOptions() {
			return this.projectsStore.items
		},
		periodOptions() {
			if (!this.filters.projectId) return this.periodsStore.items
			return this.periodsStore.items.filter(p => p.projectId === this.filters.projectId)
		},
		paymentModeOptions() {
			const modes = new Set()
			for (const project of (this.projectsStore.items || [])) {
				for (const mode of (project.paymentModes || [])) {
					if (mode.description) modes.add(mode.description)
				}
			}
			return Array.from(modes).sort().map(description => ({ label: description, value: description }))
		},
		filteredItems() {
			let items = this.invoicesStore.items || []
			if (this.filters.projectId) {
				items = items.filter(i => i.projectId === this.filters.projectId)
			}
			if (this.filters.periodId) {
				items = items.filter(i => i.periodId === this.filters.periodId)
			}
			if (this.filters.invoiceDateFrom) {
				items = items.filter(i => i.invoiceDate && i.invoiceDate >= this.filters.invoiceDateFrom)
			}
			if (this.filters.invoiceDateTo) {
				items = items.filter(i => i.invoiceDate && i.invoiceDate <= this.filters.invoiceDateTo)
			}
			if (this.filters.paymentMode) {
				items = items.filter(i => i.paymentMode === this.filters.paymentMode)
			}
			return items
		},
		totals() {
			const items = this.filteredItems
			return {
				count: items.length,
				amount: items.reduce((sum, i) => sum + (parseFloat(i.amount) || 0), 0),
				vat: items.reduce((sum, i) => sum + (parseFloat(i.vat) || 0), 0),
				total: items.reduce((sum, i) => sum + (parseFloat(i.total) || 0), 0),
			}
		},
	},
	mounted() {
		Promise.all([
			this.invoicesStore.fetchAll(),
			this.projectsStore.fetchAll(),
			this.periodsStore.fetchAll(),
		])
	},
	methods: {
		clearFilters() {
			this.filters = {
				projectId: null,
				periodId: null,
				invoiceDateFrom: '',
				invoiceDateTo: '',
				paymentMode: null,
			}
		},
		openAdd() {
			this.ui.openSlidePanel({ mode: 'add', entityType: 'invoice' })
		},
		openUpload() {
			this.ui.openSlidePanel({ mode: 'upload', entityType: 'invoice' })
		},
		openDetail(item) {
			this.ui.openSlidePanel({ mode: 'detail', entityType: 'invoice', entityId: item.id })
		},
		openEdit(item) {
			this.ui.openSlidePanel({ mode: 'edit', entityType: 'invoice', entity: item })
		},
		onAction({ name, item }) {
			if (name === 'edit') this.openEdit(item)
			else if (name === 'ocr') this.invoicesStore.runOcr(item.id)
			else if (name === 'delete') this.deleteInvoice(item)
		},
		async deleteInvoice(item) {
			if (!confirm(t('expenses', 'Are you sure you want to delete this invoice?'))) return
			try {
				await this.invoicesStore.remove(item.id)
			} catch (err) {
				console.error(err)
				alert(err.message)
			}
		},
		exportCsv() {
			const date = new Date().toISOString().slice(0, 10)
			exportToCsv(`invoices_${date}.csv`, this.columns, this.filteredItems)
		},
	},
}
</script>

<style scoped>
.exp-view {
	padding: 8px;
	min-height: 100%;
	display: flex;
	flex-direction: column;
}

.exp-view__header {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 12px;
	margin-bottom: 8px;
	flex-wrap: wrap;
}

.exp-view__header h1 {
	margin: 0;
	font-size: 20px;
	font-weight: 700;
}

.exp-view__actions {
	display: flex;
	gap: 8px;
}

.exp-view__loading {
	display: flex;
	justify-content: center;
	padding: 48px;
}

.exp-invoices__filters {
	background: var(--color-main-background);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	padding: 16px;
	margin-bottom: 16px;
}

.exp-invoices__filter-fields {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
	gap: 16px;
	margin-bottom: 16px;
}

.exp-invoices__filter-field {
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.exp-invoices__filter-field label {
	font-size: 13px;
	font-weight: 600;
	color: var(--color-text-maxcontrast);
}

.exp-invoices__filter-actions {
	display: flex;
	justify-content: flex-end;
	gap: 8px;
}

.exp-invoices__footer {
	position: sticky;
	bottom: 0;
	display: flex;
	justify-content: flex-end;
	gap: 24px;
	padding: 16px 0;
	border-top: 1px solid var(--color-border);
	margin-top: 8px;
	background: var(--color-main-background);
	z-index: 10;
}

.exp-invoices__footer-row {
	display: flex;
	flex-direction: column;
	align-items: flex-end;
	min-width: 100px;
}

.exp-invoices__footer-label {
	font-size: 12px;
	color: var(--color-text-maxcontrast);
	font-weight: 600;
}

.exp-invoices__footer-value {
	font-size: 16px;
	font-weight: 700;
}
</style>
