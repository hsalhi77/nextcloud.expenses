<template>
	<div class="exp-entity-detail" :class="{ 'exp-entity-detail--compact': entityType === 'invoice' }">
		<div v-if="loading" class="exp-entity-detail__loading">
			<NcLoadingIcon :size="24" />
		</div>
		<div v-else-if="item" class="exp-entity-detail__content">
			<dl>
				<div v-for="field in summaryFields" :key="field.key" class="exp-entity-detail__row">
					<dt>{{ field.label }}</dt>
					<dd :title="detailValue(item, field)">{{ formatValue(item, field) }}</dd>
				</div>
			</dl>

			<div v-if="entityType === 'invoice' && item.fileId" class="exp-entity-detail__related">
				<h3>{{ t('expenses', 'Attachment') }}</h3>
				<div class="exp-entity-detail__preview">
					<template v-if="attachmentKind === 'image'">
						<img v-if="!previewImageError"
							:src="attachmentUrl"
							:alt="item.fileName || ''"
							class="exp-entity-detail__preview-image"
							@error="previewImageError = true">
						<div v-else class="exp-entity-detail__preview-empty">
							{{ t('expenses', 'No preview available') }}
						</div>
					</template>
					<iframe v-else-if="attachmentKind === 'pdf'"
						:src="attachmentUrl + '#view=FitH'"
						class="exp-entity-detail__preview-pdf"
						:title="item.fileName || t('expenses', 'Attachment preview')" />
					<div v-else class="exp-entity-detail__preview-empty">
						{{ t('expenses', 'No preview available') }}
					</div>
					<a :href="attachmentUrl"
						:download="item.fileName || 'attachment'"
						class="exp-entity-detail__preview-download"
						:title="t('expenses', 'Download file')">
						<Download :size="20" />
					</a>
					<button class="exp-entity-detail__preview-delete" :title="t('expenses', 'Delete attachment')" @click="deleteAttachment">
						&times;
					</button>
				</div>
			</div>

			<div v-if="entityType === 'project'" class="exp-entity-detail__related">
				<h3>{{ t('expenses', 'Project Users') }} ({{ teamMembers.length }})</h3>
				<div v-if="teamLoading" class="exp-entity-detail__loading">
					<NcLoadingIcon :size="24" />
				</div>
				<template v-else>
				<div class="exp-entity-detail__user-add">
					<NcSelect
						v-model="selectedUser"
						:options="userOptions"
						label="label"
						:reduce="u => u.value"
						:placeholder="t('expenses', 'Select user')"
						:loading="userSearchLoading" />
					<NcButton type="secondary" :disabled="!selectedUser" @click="addUser">
						{{ t('expenses', 'Add') }}
					</NcButton>
				</div>
					<table v-if="teamMembers.length" class="exp-entity-detail__related-table exp-entity-detail__related-table--actions">
						<thead>
							<tr>
								<th>{{ t('expenses', 'User') }}</th>
								<th></th>
							</tr>
						</thead>
						<tbody>
<tr v-for="member in teamMembers" :key="member.id">
							<td :title="member.identifier">{{ member.identifier }}</td>
							<td>
								<button
									type="button"
									class="exp-entity-detail__remove-btn"
									:title="t('expenses', 'Remove')"
									:aria-label="t('expenses', 'Remove')"
									@click="removeUser(member.id)">
									×
								</button>
							</td>
						</tr>
						</tbody>
					</table>
					<div v-else class="exp-entity-detail__coming-soon">
						{{ t('expenses', 'No users have access to this project') }}
					</div>
				</template>

				<h3>{{ t('expenses', 'Payment Modes') }} ({{ (item.paymentModes || []).length }})</h3>
				<table v-if="(item.paymentModes || []).length" class="exp-entity-detail__related-table exp-entity-detail__related-table--actions">
					<thead>
						<tr>
							<th>{{ t('expenses', 'Type') }}</th>
							<th>{{ t('expenses', 'Description') }}</th>
							<th>{{ t('expenses', 'Detail') }}</th>
							<th></th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="mode in item.paymentModes" :key="mode.description">
							<td :title="formatPaymentModeType(mode.type)">{{ formatPaymentModeType(mode.type) }}</td>
							<td :title="mode.description">{{ mode.description }}</td>
							<td :title="mode.detail">{{ mode.detail }}</td>
							<td>
								<button
									type="button"
									class="exp-entity-detail__remove-btn"
									:title="t('expenses', 'Remove')"
									:aria-label="t('expenses', 'Remove')"
									@click="removePaymentMode(mode.description)">
									×
								</button>
							</td>
						</tr>
					</tbody>
				</table>
				<div v-else class="exp-entity-detail__coming-soon">
					{{ t('expenses', 'No payment modes for this project') }}
				</div>

				<h3>{{ t('expenses', 'Periods') }} ({{ relatedPeriods.length }})</h3>
				<div v-if="relatedLoading" class="exp-entity-detail__loading">
					<NcLoadingIcon :size="24" />
				</div>
				<table v-else-if="relatedPeriods.length" class="exp-entity-detail__related-table">
					<thead>
						<tr>
							<th>{{ t('expenses', 'Name') }}</th>
							<th>{{ t('expenses', 'Start') }}</th>
							<th>{{ t('expenses', 'End') }}</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="period in relatedPeriods" :key="period.id">
							<td :title="period.name">{{ period.name }}</td>
							<td>{{ formatDate(period.startDate) }}</td>
							<td>{{ formatDate(period.endDate) }}</td>
						</tr>
					</tbody>
				</table>
				<div v-else class="exp-entity-detail__coming-soon">
					{{ t('expenses', 'No periods for this project') }}
				</div>
			</div>

			<div v-if="entityType === 'period'" class="exp-entity-detail__related">
				<h3>{{ t('expenses', 'Invoices') }} ({{ relatedInvoices.length }})</h3>
				<div v-if="relatedLoading" class="exp-entity-detail__loading">
					<NcLoadingIcon :size="24" />
				</div>
				<table v-else-if="relatedInvoices.length" class="exp-entity-detail__related-table">
					<thead>
						<tr>
							<th>{{ t('expenses', 'Invoice #') }}</th>
							<th>{{ t('expenses', 'Vendor') }}</th>
							<th>{{ t('expenses', 'Amount') }}</th>
							<th>{{ t('expenses', 'Date') }}</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="invoice in relatedInvoices" :key="invoice.id">
							<td :title="invoice.invoiceNumber">{{ invoice.invoiceNumber }}</td>
							<td :title="invoice.vendor">{{ truncateText(invoice.vendor) }}</td>
							<td :title="formatAmount(invoice)">{{ truncateText(formatAmount(invoice)) }}</td>
							<td>{{ formatDate(invoice.invoiceDate) }}</td>
						</tr>
					</tbody>
				</table>
				<div v-else class="exp-entity-detail__coming-soon">
					{{ t('expenses', 'No invoices for this period') }}
				</div>
			</div>
		</div>
		<div v-else class="exp-entity-detail__empty">
			{{ t('expenses', 'Not found') }}
		</div>
	</div>
</template>

<script>
import { NcButton, NcLoadingIcon, NcSelect } from '@nextcloud/vue'
import Download from 'vue-material-design-icons/Download.vue'
import { useProjectsStore, usePeriodsStore, useInvoicesStore } from '../stores/index.js'
import { getTeam, addTeamMember, removeTeamMember, getUsers, invoiceFileUrl } from '../services/api.js'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { formatDate as formatDateValue } from '../utils/date.js'
import { formatAmount as formatNumber } from '../utils/number.js'

const MAX_TEXT_LENGTH = 36

export default {
	name: 'EntityDetail',
	components: { NcButton, NcLoadingIcon, NcSelect, Download },
	props: {
		entityType: { type: String, required: true },
		entityId: { type: Number, required: true },
	},
	setup() {
		const projectsStore = useProjectsStore()
		const periodsStore = usePeriodsStore()
		const invoicesStore = useInvoicesStore()
		return { projectsStore, periodsStore, invoicesStore, t }
	},
		data() {
		return {
			previewImageError: false,
			loading: false,
			relatedLoading: false,
			relatedPeriods: [],
			relatedInvoices: [],
			teamMembers: [],
			teamLoading: false,
			userOptions: [],
			userSearchLoading: false,
			selectedUser: null,
		}
	},
	computed: {
		store() {
			switch (this.entityType) {
			case 'project': return this.projectsStore
			case 'period': return this.periodsStore
			case 'invoice': return this.invoicesStore
			default: return null
			}
		},
		item() {
			return this.store?.byId(this.entityId) || null
		},
		attachmentUrl() {
			if (this.entityType !== 'invoice' || !this.item?.fileId) return null
			return invoiceFileUrl(this.entityId)
		},
		attachmentKind() {
			const name = this.item?.fileName || ''
			const ext = name.split('.').pop()?.toLowerCase() || ''
			if (['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'].includes(ext)) return 'image'
			if (ext === 'pdf') return 'pdf'
			return 'other'
		},
		summaryFields() {
			switch (this.entityType) {
			case 'project':
				return [
					{ key: 'name', label: t('expenses', 'Name') },
					{ key: 'description', label: t('expenses', 'Description') },
					{ key: 'budget', label: t('expenses', 'Budget') },
					{ key: 'currency', label: t('expenses', 'Currency') },
				]
			case 'period':
				return [
					{ key: 'projectId', label: t('expenses', 'Project'), formatter: this.formatProject },
					{ key: 'name', label: t('expenses', 'Name') },
					{ key: 'startDate', label: t('expenses', 'Start Date'), formatter: formatDateValue },
					{ key: 'endDate', label: t('expenses', 'End Date'), formatter: formatDateValue },
				]
			case 'invoice':
				return [
					{ key: 'invoiceNumber', label: t('expenses', 'Invoice Number') },
					{ key: 'projectId', label: t('expenses', 'Project'), formatter: this.formatProject },
					{ key: 'periodId', label: t('expenses', 'Period'), formatter: this.formatPeriod },
					{ key: 'vendor', label: t('expenses', 'Vendor') },
					{ key: 'description', label: t('expenses', 'Description') },
					{ key: 'amount', label: t('expenses', 'Net Amount') },
					{ key: 'vat', label: t('expenses', 'VAT / Tax') },
					{ key: 'total', label: t('expenses', 'Total Amount') },
					{ key: 'currency', label: t('expenses', 'Currency') },
					{ key: 'exchangeRate', label: t('expenses', 'Exchange Rate') },
					{ key: 'convertedAmount', label: t('expenses', 'Converted Amount') },
					{ key: 'paymentMode', label: t('expenses', 'Payment Mode') },
					{ key: 'paidBy', label: t('expenses', 'Paid By') },
					{ key: 'invoiceDate', label: t('expenses', 'Date'), formatter: formatDateValue },
				]
			default:
				return []
			}
		},
	},
	async mounted() {
		await this.loadDetail()
	},
	watch: {
		entityId() {
			this.loadDetail()
		},
	},
	methods: {
		async loadDetail() {
			this.previewImageError = false
			if (!this.item) {
				this.loading = true
				try {
					await this.store.fetchOne(this.entityId)
				} finally {
					this.loading = false
				}
			}
			if (this.entityType === 'project' || this.entityType === 'period') {
				this.loadRelated()
			}
			if (this.entityType === 'project') {
				this.loadTeam()
				this.loadUsers()
			}
		},
		async loadRelated() {
			this.relatedLoading = true
			try {
				const promises = []
				if (this.entityType === 'project') {
					promises.push(this.periodsStore.fetchAll())
				} else if (this.entityType === 'period') {
					promises.push(this.invoicesStore.fetchAll())
				}
				await Promise.all(promises)
				if (this.entityType === 'project') {
					this.relatedPeriods = this.periodsStore.items.filter(p => p.projectId === this.entityId)
				} else if (this.entityType === 'period') {
					this.relatedInvoices = this.invoicesStore.items.filter(i => i.periodId === this.entityId)
				}
			} catch (err) {
				console.error(err)
			} finally {
				this.relatedLoading = false
			}
		},
		formatDate(date) {
			return formatDateValue(date)
		},
		async deleteAttachment() {
			if (!this.item || !this.item.fileId) return
			if (!confirm(t('expenses', 'Delete this attachment? The invoice record will be kept.'))) return
			try {
				await this.invoicesStore.removeFile(this.entityId)
			} catch (err) {
				console.error(err)
				alert(err.message)
			}
		},
		formatAmount(invoice) {
			const value = invoice.convertedAmount ?? invoice.amount
			const currency = invoice.convertedAmount != null && invoice.currency
				? this.projectsStore.byId(invoice.projectId)?.currency || invoice.currency
				: invoice.currency
			if (value === null || value === undefined || value === '') return ''
			return `${formatNumber(value)} ${currency || ''}`.trim()
		},
		formatValue(item, field) {
			let value = item[field.key]
			if (field.formatter) return field.formatter(value, item)
			if (value === null || value === undefined) return ''
			return value
		},
		truncateText(value) {
			if (value === null || value === undefined || value === '') return ''
			const str = String(value)
			return str.length > MAX_TEXT_LENGTH ? `${str.slice(0, MAX_TEXT_LENGTH)}…` : str
		},
		detailValue(item, field) {
			const value = this.formatValue(item, field)
			if (value === null || value === undefined || value === '') return undefined
			return String(value)
		},
		formatProject(id) {
			const project = this.projectsStore.byId(id)
			return project?.name || id
		},
		formatPeriod(id) {
			const period = this.periodsStore.byId(id)
			return period?.name || id
		},
		formatPaymentModeType(type) {
			const labels = {
				card: t('expenses', 'Card'),
				cash: t('expenses', 'Cash'),
				transfer: t('expenses', 'Transfer'),
				online: t('expenses', 'Online'),
			}
			return labels[type] || type
		},
		async loadTeam() {
			this.teamLoading = true
			try {
				this.teamMembers = await getTeam(this.entityId)
			} catch (err) {
				console.error(err)
			} finally {
				this.teamLoading = false
			}
		},
		async loadUsers() {
			this.userSearchLoading = true
			try {
				this.userOptions = await getUsers('')
			} catch (err) {
				console.error(err)
				this.userOptions = []
			} finally {
				this.userSearchLoading = false
			}
		},
		async addUser() {
			if (!this.selectedUser) return
			try {
				await addTeamMember(this.entityId, { type: 'user', identifier: this.selectedUser })
				this.selectedUser = null
				await this.loadTeam()
			} catch (err) {
				console.error(err)
				alert(err.message)
			}
		},
		async removeUser(id) {
			if (!confirm(t('expenses', 'Are you sure you want to remove this user?'))) return
			try {
				await removeTeamMember(id)
				await this.loadTeam()
			} catch (err) {
				console.error(err)
				alert(err.message)
			}
		},
		async removePaymentMode(description) {
			if (!confirm(t('expenses', 'Are you sure you want to remove this payment mode?'))) return
			try {
				const modes = (this.item.paymentModes || []).filter(m => m.description !== description)
				await this.projectsStore.update(this.entityId, { paymentModes: modes })
			} catch (err) {
				console.error(err)
				alert(err.message)
			}
		},
	},
}
</script>

<style scoped>
.exp-entity-detail {
	padding: 8px 0;
}

.exp-entity-detail__loading {
	display: flex;
	justify-content: center;
	padding: 48px;
}

.exp-entity-detail__content dl {
	margin: 0;
}

.exp-entity-detail__row {
	display: flex;
	justify-content: space-between;
	gap: 16px;
	padding: 10px 0;
	border-bottom: 1px solid var(--color-border);
}

/* Compact variant (invoice): tight rows so the whole invoice + attachment
   fits in the slide panel without scrolling. */
.exp-entity-detail--compact {
	padding: 0;
}

.exp-entity-detail--compact .exp-entity-detail__row {
	padding: 2px 0;
	gap: 10px;
	font-size: 12px;
	line-height: 1.25;
}

.exp-entity-detail--compact .exp-entity-detail__related {
	margin-top: 6px;
}

.exp-entity-detail--compact .exp-entity-detail__related h3 {
	margin: 4px 0 4px;
	font-size: 12px;
}

.exp-entity-detail--compact .exp-entity-detail__preview {
	height: 220px;
}

.exp-entity-detail__row:last-child {
	border-bottom: none;
}

.exp-entity-detail__row dt {
	color: var(--color-text-maxcontrast);
	font-weight: 600;
}

.exp-entity-detail__row dd {
	margin: 0;
	text-align: right;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
	min-width: 0;
}

.exp-entity-detail__empty {
	padding: 48px;
	text-align: center;
	color: var(--color-text-maxcontrast);
}

.exp-entity-detail__related {
	margin-top: 24px;
}

.exp-entity-detail__related h3 {
	margin: 16px 0 8px;
	font-size: 15px;
	font-weight: 700;
}

.exp-entity-detail__related h3:first-child {
	margin-top: 0;
}

.exp-entity-detail__related-table {
	width: 100%;
	table-layout: fixed;
	border-collapse: collapse;
}

.exp-entity-detail__related-table th,
.exp-entity-detail__related-table td {
	text-align: left;
	padding: 6px 8px;
	border-bottom: 1px solid var(--color-border);
	font-size: 12px;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.exp-entity-detail__related-table--actions th:last-child,
.exp-entity-detail__related-table--actions td:last-child {
	width: 28px;
	padding-inline: 4px;
}

.exp-entity-detail__related-table th {
	font-weight: 600;
	color: var(--color-text-maxcontrast);
	font-size: 11px;
	text-transform: uppercase;
}

.exp-entity-detail__coming-soon {
	padding: 24px;
	text-align: center;
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}

.exp-entity-detail__user-add {
	display: flex;
	gap: 8px;
	align-items: flex-start;
	margin-bottom: 12px;
}

.exp-entity-detail__preview {
	position: relative;
	display: flex;
	align-items: center;
	justify-content: center;
	overflow: hidden;
	height: 260px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	background: var(--color-background-hover);
}

.exp-entity-detail__preview-image {
	width: 100%;
	height: 100%;
	object-fit: contain;
}

.exp-entity-detail__preview-pdf {
	width: 100%;
	height: 100%;
	border: none;
}

.exp-entity-detail__preview-empty {
	padding: 24px;
	text-align: center;
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}

.exp-entity-detail__preview-download {
	position: absolute;
	bottom: 8px;
	inset-inline-end: 8px;
	display: flex;
	align-items: center;
	justify-content: center;
	width: 32px;
	height: 32px;
	border-radius: 50%;
	background: var(--color-main-background);
	color: var(--color-text-maxcontrast);
	box-shadow: var(--color-box-shadow);
}

.exp-entity-detail__preview-download:hover {
	color: var(--color-main-text);
}

.exp-entity-detail__preview-download :deep(svg) {
	fill: currentColor;
}

.exp-entity-detail__preview-delete {
	position: absolute;
	top: 8px;
	inset-inline-end: 8px;
	display: flex;
	align-items: center;
	justify-content: center;
	width: 32px;
	height: 32px;
	border: none;
	border-radius: 50%;
	background: var(--color-main-background);
	color: var(--color-error);
	box-shadow: var(--color-box-shadow);
	font-size: 18px;
	line-height: 1;
	cursor: pointer;
	padding: 0;
}

.exp-entity-detail__preview-delete:hover {
	background: var(--color-background-hover);
}

.exp-entity-detail__user-add .v-select {
	flex: 1;
}

.exp-entity-detail__remove-btn {
	color: #e9322d !important;
}

.exp-entity-detail__remove-btn :deep(svg) {
	fill: #e9322d;
}
</style>

<style>
.exp-entity-detail__remove-btn {
	color: #e9322d !important;
	background: transparent !important;
	border: none !important;
	box-shadow: none !important;
	min-height: auto !important;
	min-width: auto !important;
	width: 28px;
	height: 28px;
	margin: 0;
	padding: 0;
	border-radius: var(--border-radius-element, var(--border-radius));
	font-size: 18px;
	font-weight: bold;
	line-height: 1;
	cursor: pointer;
}

.exp-entity-detail__remove-btn:hover,
.exp-entity-detail__remove-btn:focus {
	background: var(--color-background-hover) !important;
}
</style>
