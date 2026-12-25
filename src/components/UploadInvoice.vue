<template>
	<div class="exp-form" :class="{ 'exp-form--panel': inPanel }">
		<div class="exp-form__fields">
			<div class="exp-form__field">
				<div class="exp-form__field-label">
					{{ t('expenses', 'Project') }}
					<span class="exp-form__required">*</span>
				</div>
				<NcSelect
					v-model="form.projectId"
					:options="projectsStore.items"
					label="name"
					:reduce="p => p.id"
					:placeholder="t('expenses', 'Project')"
					:required="true" />
			</div>
			<div class="exp-form__field">
				<div class="exp-form__field-label">
					{{ t('expenses', 'Period') }}
					<span class="exp-form__required">*</span>
				</div>
				<NcSelect
					v-model="form.periodId"
					:options="periodOptions"
					label="name"
					:reduce="p => p.id"
					:placeholder="t('expenses', 'Period')"
					:required="true" />
			</div>
			<div class="exp-form__field">
				<label for="field-invoice-image" class="exp-form__field-label">
					{{ t('expenses', 'Invoice Image or PDF') }}
					<span class="exp-form__required">*</span>
				</label>
				<div class="exp-form__file">
					<input id="field-invoice-image" ref="fileInput" type="file" accept="image/*,.pdf" :multiple="false" @change="onFileChange">
					<span class="exp-form__file-hint">{{ t('expenses', 'One image or PDF per invoice') }}</span>
				</div>
				<div v-if="file" class="exp-form__file-selected">
					<FilePdfBox v-if="isPdf" :size="20" />
					<ImageIcon v-else :size="20" />
					<span :title="file.name">{{ file.name }}</span>
					<button
						type="button"
						class="exp-form__file-selected-remove"
						:title="t('expenses', 'Remove selected file')"
						:aria-label="t('expenses', 'Remove selected file')"
						@click="clearFile">
						&times;
					</button>
				</div>
			</div>
			<NcTextField v-model="form.invoiceNumber" :label="t('expenses', 'Invoice Number')" />
			<NcDateTimePicker v-model="form.invoiceDate" :label="t('expenses', 'Invoice Date')" type="date" :format="dateFormat" value-type="YYYY-MM-DD" :append-to-body="true" />
			<NcTextField v-model="form.vendor" :label="t('expenses', 'Vendor')" />
			<div class="exp-form__field">
				<div class="exp-form__field-label">
					{{ t('expenses', 'Paid By') }}
					<span class="exp-form__required">*</span>
				</div>
				<NcSelect
					v-model="form.paidBy"
					:options="paidByOptions"
					label="label"
					:reduce="u => u.value"
					:placeholder="t('expenses', 'Paid By')"
					:required="true" />
			</div>
			<NcSelect
				v-model="form.paymentMode"
				:options="paymentModeOptions"
				label="label"
				:reduce="m => m.value"
				:placeholder="t('expenses', 'Payment Mode')" />
			<NcTextArea v-model="form.description" :label="t('expenses', 'Description')" />
			<NcTextField v-model="form.amount" :label="t('expenses', 'Net Amount')" type="number" />
			<NcTextField v-model="form.vat" :label="t('expenses', 'VAT / Tax')" type="number" />
			<NcTextField v-model="form.total" :label="t('expenses', 'Total Amount')" type="number" />
			<NcSelect
				v-model="form.currency"
				:options="currencyOptions"
				label="label"
				:reduce="c => c.value"
				:placeholder="t('expenses', 'Currency')" />
			<NcTextField
				v-if="showConversion"
				v-model="form.exchangeRate"
				:label="t('expenses', 'Exchange Rate')"
				type="number" />
			<div v-if="showConversion" class="exp-form__conversion">
				<span>{{ t('expenses', 'Converted amount') }}: <strong>{{ formattedConvertedAmount }}</strong> {{ projectCurrency }}</span>
			</div>
		</div>
		<div v-if="ocrData" class="exp-form__ocr-status">
			<NcLoadingIcon v-if="ocrLoading" :size="20" />
			<span v-if="ocrLoading">{{ t('expenses', 'Reading invoice...') }}</span>
			<span v-else-if="ocrError" class="exp-form__ocr-status--error">{{ t('expenses', 'Could not read invoice automatically. Please fill in the fields below.') }}</span>
		</div>
		<div v-if="!inPanel" class="exp-form__actions">
			<NcButton type="primary" :disabled="!file" @click="submit">{{ t('expenses', 'Upload & Save') }}</NcButton>
			<NcButton type="tertiary" @click="$emit('cancel')">{{ t('expenses', 'Cancel') }}</NcButton>
		</div>
	</div>
</template>

<script>
import { NcButton, NcTextField, NcTextArea, NcSelect, NcDateTimePicker, NcLoadingIcon } from '@nextcloud/vue'
import { useProjectsStore, usePeriodsStore, useSettingsStore } from '../stores/index.js'
import { postForm, getTeam, getUsers } from '../services/api.js'
import { getCurrentUser } from '@nextcloud/auth'
import { translate as t } from '@nextcloud/l10n'
import { getDateFormatForLocale } from '../utils/date.js'
import FilePdfBox from 'vue-material-design-icons/FilePdfBox.vue'
import ImageIcon from 'vue-material-design-icons/Image.vue'

export default {
	name: 'UploadInvoice',
	components: { NcButton, NcTextField, NcTextArea, NcSelect, NcDateTimePicker, NcLoadingIcon, FilePdfBox, ImageIcon },
	props: {
		projectCurrency: { type: String, default: 'USD' },
		inPanel: { type: Boolean, default: false },
	},
	emits: ['save', 'cancel'],
	setup() {
		const settingsStore = useSettingsStore()
		const projectsStore = useProjectsStore()
		const periodsStore = usePeriodsStore()
		return { settingsStore, projectsStore, periodsStore, t }
	},
	data() {
		return {
			file: null,
			ocrData: false,
			ocrLoading: false,
			ocrError: false,
			projectUsers: [],
			form: {
				projectId: null,
				periodId: null,
				invoiceNumber: '',
				invoiceDate: null,
				vendor: '',
				description: '',
				amount: '',
				vat: '',
				total: '',
				currency: 'USD',
				exchangeRate: '',
				paidBy: '',
				paymentMode: null,
			},
		}
	},
	computed: {
		dateFormat() {
			return getDateFormatForLocale()
		},
		currencyOptions() {
			return this.settingsStore.currencyList.map(c => ({ label: c, value: c }))
		},
		periodOptions() {
			if (!this.form.projectId) return []
			return this.periodsStore.items.filter(p => p.projectId === this.form.projectId)
		},
		paymentModeOptions() {
			const project = this.projectsStore.byId(this.form.projectId)
			return (project?.paymentModes || []).map(m => ({ label: m.description, value: m.description }))
		},
		projectCurrency() {
			const project = this.projectsStore.byId(this.form.projectId)
			return project?.currency || 'USD'
		},
		showConversion() {
			return this.form.currency && this.projectCurrency && this.form.currency !== this.projectCurrency
		},
		convertedAmount() {
			if (!this.showConversion) return null
			const amount = parseFloat(this.form.amount) || 0
			const rate = parseFloat(this.form.exchangeRate) || 0
			if (!amount || !rate) return null
			return amount * rate
		},
		formattedConvertedAmount() {
			return this.convertedAmount !== null ? this.convertedAmount.toFixed(2) : '—'
		},
		paidByOptions() {
			return this.projectUsers
		},
		isPdf() {
			return this.file && this.file.type === 'application/pdf'
		},
	},
	async mounted() {
		await Promise.all([this.projectsStore.fetchAll(), this.periodsStore.fetchAll(), this.settingsStore.fetch()])
		if (!this.form.currency && this.projectCurrency) {
			this.form.currency = this.projectCurrency
		}
		if (this.form.projectId) {
			await this.loadProjectUsers(this.form.projectId)
		}
	},
	watch: {
		'form.projectId'(newVal) {
			this.form.periodId = null
			this.form.paymentMode = null
			this.form.paidBy = null
			const project = this.projectsStore.byId(newVal)
			if (project?.currency) this.form.currency = project.currency
			this.loadProjectUsers(newVal)
		},
	},
	methods: {
		async loadProjectUsers(projectId) {
			if (!projectId) {
				this.projectUsers = []
				return
			}
			try {
				const [members, allUsers] = await Promise.all([
					getTeam(projectId),
					getUsers(''),
				])
				const labelMap = {}
				for (const u of allUsers) {
					labelMap[u.value] = u.label
				}
				const currentUser = getCurrentUser()
				if (currentUser) {
					labelMap[currentUser.uid] = currentUser.displayName
				}

				const options = []
				const seen = new Set()
				const addOption = (uid) => {
					if (!uid || seen.has(uid)) return
					seen.add(uid)
					options.push({ label: labelMap[uid] || uid, value: uid })
				}

				const project = this.projectsStore.byId(projectId)
				if (project?.ownerUid) {
					addOption(project.ownerUid)
				}
				for (const member of members) {
					if (member.type === 'user') {
						addOption(member.identifier)
					}
				}

				this.projectUsers = options

				const currentUid = currentUser?.uid
				const currentValue = this.form.paidBy
				if (!currentValue || !options.find(o => o.value === currentValue)) {
					const defaultOption = options.find(o => o.value === currentUid) || options[0]
					this.form.paidBy = defaultOption?.value || null
				}
			} catch (err) {
				console.error(err)
				this.projectUsers = []
			}
		},
		clearFile() {
			this.file = null
			if (this.$refs.fileInput) {
				this.$refs.fileInput.value = ''
			}
		},
		async onFileChange(event) {
			const file = event.target.files[0]
			if (!file) return
			this.file = file
			this.ocrData = true
			this.ocrLoading = true
			this.ocrError = false
			try {
				const formData = new FormData()
				formData.append('file', file)
				const result = await postForm('/invoices/ocr-preview', formData)
				if (result && result.status === 'done') {
					if (result.invoiceNumber) this.form.invoiceNumber = result.invoiceNumber
					if (result.vendor) this.form.vendor = result.vendor
					if (result.description) this.form.description = result.description
					if (result.amount) this.form.amount = result.amount
					if (result.vat) this.form.vat = result.vat
					if (result.total) this.form.total = result.total
					if (result.date) this.form.invoiceDate = result.date
				} else {
					this.ocrError = true
				}
			} catch (err) {
				console.error(err)
				this.ocrError = true
			} finally {
				this.ocrLoading = false
			}
		},
		submit() {
			if (!this.form.projectId || !this.form.periodId) {
				alert(t('expenses', 'Project and period are required'))
				return
			}
			const payload = {
				...this.form,
				amount: this.form.amount ? parseFloat(this.form.amount) : null,
				vat: this.form.vat ? parseFloat(this.form.vat) : null,
				total: this.form.total ? parseFloat(this.form.total) : null,
				paymentMode: this.form.paymentMode || null,
			}
			if (this.showConversion) {
				payload.exchangeRate = this.form.exchangeRate ? parseFloat(this.form.exchangeRate) : null
				payload.convertedAmount = this.convertedAmount
			}
			this.$emit('save', payload, this.file)
		},
	},
}
</script>

<style scoped>
.exp-form {
	max-width: 500px;
	display: flex;
	flex-direction: column;
	gap: 16px;
}
.exp-form--panel {
	max-width: none;
}
.exp-form__file {
	display: flex;
	flex-direction: column;
	gap: 6px;
}
.exp-form__file input[type="file"] {
	width: 100%;
}
.exp-form__file-hint {
	font-size: 12px;
	color: var(--color-text-maxcontrast);
}
.exp-form__file-selected {
	display: flex;
	align-items: center;
	gap: 8px;
	padding: 8px 12px;
	background: var(--color-background-dark);
	border-radius: var(--border-radius);
	font-size: 13px;
}
.exp-form__file-selected span {
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
	flex: 1;
}
.exp-form__file-selected-remove {
	margin-inline-start: auto;
	display: flex;
	align-items: center;
	justify-content: center;
	width: 24px;
	height: 24px;
	border: none;
	border-radius: 50%;
	background: transparent;
	color: var(--color-error);
	font-size: 18px;
	font-weight: bold;
	line-height: 1;
	cursor: pointer;
	padding: 0;
}
.exp-form__file-selected-remove:hover,
.exp-form__file-selected-remove:focus {
	background: var(--color-background-hover);
}
.exp-form__field {
	display: flex;
	flex-direction: column;
	gap: 6px;
}

.exp-form__field-label {
	font-size: 14px;
	font-weight: 600;
	color: var(--color-text-maxcontrast);
}

.exp-form__required {
	color: #e9322d;
}

.exp-form__fields {
	display: flex;
	flex-direction: column;
	gap: 12px;
}
.exp-form__ocr-status {
	display: flex;
	align-items: center;
	gap: 8px;
	padding: 10px 14px;
	border-radius: var(--border-radius);
	background: var(--color-background-dark);
	font-size: 13px;
}
.exp-form__ocr-status--error {
	background: var(--color-error-light);
	color: var(--color-error-text);
}
.exp-form__actions {
	display: flex;
	gap: 8px;
}
</style>
