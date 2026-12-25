<template>
	<form ref="form" class="exp-entity-form" @submit.prevent="submit">
		<div v-if="loadingReferences" class="exp-entity-form__loading">
			<NcLoadingIcon :size="32" />
		</div>
		<div v-for="field in fields" :key="field.key" class="exp-entity-form__field">
			<label :for="`field-${field.key}`">
				{{ field.label }}
				<span v-if="field.required" class="exp-entity-form__required">*</span>
			</label>

			<NcTextField
				v-if="field.type === 'text' || field.type === 'number'"
				:id="`field-${field.key}`"
				v-model="form[field.key]"
				:type="field.type"
				:required="field.required"
				:label="field.label"
				:show-trailing-button="false" />

			<NcDateTimePicker
				v-else-if="field.type === 'date'"
				:id="`field-${field.key}`"
				v-model="form[field.key]"
				:type="'date'"
				:format="dateFormat"
				value-type="YYYY-MM-DD"
				:append-to-body="true"
				:required="field.required"
				:label="field.label" />

			<NcTextArea
				v-else-if="field.type === 'textarea'"
				:id="`field-${field.key}`"
				v-model="form[field.key]"
				:required="field.required"
				:label="field.label" />

			<NcSelect
				v-else-if="field.type === 'select'"
				:id="`field-${field.key}`"
				v-model="form[field.key]"
				:options="field.options"
				:label="field.optionLabel || 'label'"
				:reduce="field.optionValue ? v => v[field.optionValue] : v => v"
				:required="field.required"
				:placeholder="field.label" />
		</div>

		<template v-if="showConversion">
			<div class="exp-entity-form__field">
				<label for="field-exchangeRate">
					{{ t('expenses', 'Exchange Rate') }}
					<span class="exp-entity-form__required">*</span>
				</label>
				<NcTextField
					id="field-exchangeRate"
					v-model="form.exchangeRate"
					type="number"
					:label="t('expenses', 'Exchange Rate')"
					:show-trailing-button="false" />
			</div>
			<div class="exp-entity-form__conversion">
				<span class="exp-entity-form__conversion-label">{{ t('expenses', 'Converted amount') }}:</span>
				<strong>{{ formattedConvertedAmount }}</strong>
				<span class="exp-entity-form__conversion-currency">{{ projectCurrency }}</span>
			</div>
		</template>

		<div v-if="entityType === 'project'" class="exp-entity-form__payment-modes">
			<h4>{{ t('expenses', 'Payment modes') }}</h4>
			<div v-for="(mode, index) in form.paymentModes" :key="index" class="exp-entity-form__payment-mode">
				<NcSelect
					v-model="mode.type"
					:options="paymentModeTypes"
					label="label"
					:reduce="t => t.value"
					:placeholder="t('expenses', 'Type')" />
				<NcTextField v-model="mode.description" :label="t('expenses', 'Description')" />
				<NcTextField
					v-if="mode.type === 'card'"
					v-model="mode.detail"
					:label="t('expenses', 'Card Number')" />
				<NcTextField
					v-if="mode.type === 'cash'"
					v-model="mode.detail"
					:label="t('expenses', 'Petty Cash Name')" />
				<NcButton type="tertiary" @click="removePaymentMode(index)">
					{{ t('expenses', 'Remove') }}
				</NcButton>
			</div>
			<NcButton type="secondary" @click="addPaymentMode">
				{{ t('expenses', 'Add payment mode') }}
			</NcButton>
		</div>

		<div v-if="entityType === 'project'" class="exp-entity-form__team">
			<h4>{{ t('expenses', 'Project Users') }}</h4>
			<div class="exp-entity-form__user-add">
				<NcSelect
					v-model="selectedUser"
					:options="userOptions"
					label="label"
					:reduce="u => u.value"
					:placeholder="t('expenses', 'Select user')"
					:loading="userSearchLoading" />
				<NcButton type="secondary" :disabled="!selectedUser" @click="addProjectUser">
					{{ t('expenses', 'Add') }}
				</NcButton>
			</div>
			<div v-if="form.teamMembers && form.teamMembers.length" class="exp-entity-form__team-list">
				<div v-for="(member, index) in form.teamMembers" :key="member.identifier" class="exp-entity-form__team-member">
					<span>{{ member.identifier }}</span>
					<button
						type="button"
						class="exp-entity-form__remove-btn"
						:title="t('expenses', 'Remove')"
						@click="removeProjectUser(index)">
						×
					</button>
				</div>
			</div>
		</div>
	</form>
</template>

<script>
import { NcButton, NcTextField, NcTextArea, NcSelect, NcLoadingIcon, NcDateTimePicker } from '@nextcloud/vue'
import { useUiStore } from '../stores/ui.js'
import { useProjectsStore, usePeriodsStore, useSettingsStore } from '../stores/index.js'
import { getUsers, getTeam } from '../services/api.js'
import { getCurrentUser } from '@nextcloud/auth'
import { translate as t } from '@nextcloud/l10n'
import { isValidDate, getDateFormatForLocale } from '../utils/date.js'

export default {
	name: 'EntityForm',
	components: {
		NcButton,
		NcTextField,
		NcTextArea,
		NcSelect,
		NcLoadingIcon,
		NcDateTimePicker,
	},
	props: {
		mode: { type: String, required: true },
		entityType: { type: String, required: true },
		entity: { type: Object, default: null },
	},
	setup() {
		const ui = useUiStore()
		const projectsStore = useProjectsStore()
		const periodsStore = usePeriodsStore()
		const settingsStore = useSettingsStore()
		return { ui, projectsStore, periodsStore, settingsStore, t }
	},
	data() {
		return {
			form: {},
			loadingReferences: false,
			selectedUser: null,
			userOptions: [],
			userSearchLoading: false,
			projectUsers: [],
		}
	},
	computed: {
		dateFormat() {
			return getDateFormatForLocale()
		},
		currencyOptions() {
			return this.settingsStore.currencyList.map(c => ({ label: c, value: c }))
		},
		projectOptions() {
			return this.projectsStore.items
		},
		periodOptions() {
			const projectId = this.form.projectId
			if (!projectId) return this.periodsStore.items
			return this.periodsStore.items.filter(p => p.projectId === projectId)
		},
		projectCurrency() {
			if (this.entityType !== 'invoice') return null
			const project = this.projectsStore.byId(this.form.projectId)
			return project?.currency || null
		},
		showConversion() {
			if (this.entityType !== 'invoice') return false
			if (!this.form.currency || !this.projectCurrency) return false
			return this.form.currency !== this.projectCurrency
		},
		convertedAmount() {
			if (!this.showConversion) return null
			const amount = parseFloat(this.form.amount) || 0
			const rate = parseFloat(this.form.exchangeRate) || 0
			if (!amount || !rate) return null
			return amount * rate
		},
		formattedConvertedAmount() {
			if (this.convertedAmount === null) return '—'
			return this.convertedAmount.toFixed(2)
		},
		paymentModeTypes() {
			return [
				{ label: this.t('expenses', 'Card'), value: 'card' },
				{ label: this.t('expenses', 'Cash'), value: 'cash' },
				{ label: this.t('expenses', 'Transfer'), value: 'transfer' },
				{ label: this.t('expenses', 'Online'), value: 'online' },
			]
		},
		paymentModeOptions() {
			if (this.entityType !== 'invoice') return []
			const project = this.projectsStore.byId(this.form.projectId)
			return (project?.paymentModes || []).map(m => ({ label: m.description, value: m.description }))
		},
		paidByOptions() {
			if (this.entityType !== 'invoice') return []
			return this.projectUsers
		},
		fields() {
			switch (this.entityType) {
			case 'project':
				return [
					{ key: 'name', label: t('expenses', 'Name'), type: 'text', required: true },
					{ key: 'description', label: t('expenses', 'Description'), type: 'textarea' },
					{ key: 'budget', label: t('expenses', 'Budget'), type: 'number' },
					{ key: 'currency', label: t('expenses', 'Currency'), type: 'select', options: this.currencyOptions, optionLabel: 'label', optionValue: 'value', required: true },
				]
			case 'period':
				return [
					{ key: 'projectId', label: t('expenses', 'Project'), type: 'select', options: this.projectOptions, optionLabel: 'name', optionValue: 'id', required: true },
					{ key: 'name', label: t('expenses', 'Name'), type: 'text', required: true },
					{ key: 'startDate', label: t('expenses', 'Start Date'), type: 'date' },
					{ key: 'endDate', label: t('expenses', 'End Date'), type: 'date' },
				]
			case 'invoice':
				return [
					{ key: 'projectId', label: t('expenses', 'Project'), type: 'select', options: this.projectOptions, optionLabel: 'name', optionValue: 'id', required: true },
					{ key: 'periodId', label: t('expenses', 'Period'), type: 'select', options: this.periodOptions, optionLabel: 'name', optionValue: 'id', required: true },
					{ key: 'invoiceNumber', label: t('expenses', 'Invoice Number'), type: 'text' },
					{ key: 'invoiceDate', label: t('expenses', 'Invoice Date'), type: 'date' },
					{ key: 'vendor', label: t('expenses', 'Vendor'), type: 'text' },
					{ key: 'description', label: t('expenses', 'Description'), type: 'textarea' },
					{ key: 'amount', label: t('expenses', 'Net Amount'), type: 'number', required: true },
					{ key: 'vat', label: t('expenses', 'VAT / Tax'), type: 'number' },
					{ key: 'total', label: t('expenses', 'Total Amount'), type: 'number' },
					{ key: 'currency', label: t('expenses', 'Currency'), type: 'select', options: this.currencyOptions, optionLabel: 'label', optionValue: 'value', required: true },
					{ key: 'paymentMode', label: t('expenses', 'Payment Mode'), type: 'select', options: this.paymentModeOptions, optionLabel: 'label', optionValue: 'value' },
					{ key: 'paidBy', label: t('expenses', 'Paid By'), type: 'select', options: this.paidByOptions, optionLabel: 'label', optionValue: 'value', required: true },
				]
			default:
				return []
			}
		},
	},
	watch: {
		entity: {
			immediate: true,
			handler(entity) {
				this.form = entity ? { ...entity } : {}
				this.fields.forEach(field => {
					if (this.form[field.key] === undefined) {
						this.$set(this.form, field.key, field.type === 'textarea' ? '' : null)
				}
				})
			if (this.entityType === 'project' && !Array.isArray(this.form.paymentModes)) {
				this.$set(this.form, 'paymentModes', [])
			}
			if (this.entityType === 'project' && !Array.isArray(this.form.teamMembers)) {
				this.$set(this.form, 'teamMembers', [])
			}
			if (this.entityType === 'invoice' && !this.form.currency && this.projectCurrency) {
					this.$set(this.form, 'currency', this.projectCurrency)
				}
			},
		},
		'form.projectId'(newVal, oldVal) {
			if (this.entityType === 'invoice' && newVal !== oldVal) {
				const project = this.projectsStore.byId(newVal)
				const baseCurrency = project?.currency || null
				if (baseCurrency && !this.form.currency) {
					this.$set(this.form, 'currency', baseCurrency)
				}
				if (this.form.periodId && !this.periodOptions.find(p => p.id === this.form.periodId)) {
					this.$set(this.form, 'periodId', null)
				}
				this.loadProjectUsers(newVal)
			}
		},
		showConversion(newVal) {
			if (!newVal) {
				this.$set(this.form, 'exchangeRate', null)
				this.$set(this.form, 'convertedAmount', null)
			}
		},
	},
	async mounted() {
		this.loadingReferences = true
		await this.loadReferences()
		if (this.entityType === 'invoice' && this.form.projectId) {
			await this.loadProjectUsers(this.form.projectId)
		}
		this.loadingReferences = false
	},
	methods: {
		async loadReferences() {
			const promises = []
			if (this.entityType === 'project' || this.entityType === 'period' || this.entityType === 'invoice') {
				promises.push(this.projectsStore.fetchAll())
			}
			if (this.entityType === 'invoice' || this.entityType === 'period') {
				promises.push(this.periodsStore.fetchAll())
			}
			promises.push(this.settingsStore.fetch())
			if (this.entityType === 'project') {
				promises.push(this.loadUsers())
			}
			await Promise.all(promises)
			if (this.entityType === 'invoice' && !this.form.currency && this.projectCurrency) {
				this.$set(this.form, 'currency', this.projectCurrency)
			}
		},
		async loadUsers() {
			this.userSearchLoading = true
			try {
				this.userOptions = await getUsers('')
			} catch (err) {
				console.error(err)
			} finally {
				this.userSearchLoading = false
			}
		},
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
					this.$set(this.form, 'paidBy', defaultOption?.value || null)
				}
			} catch (err) {
				console.error(err)
				this.projectUsers = []
			}
		},
		addProjectUser() {
			if (!this.selectedUser) return
			if (!Array.isArray(this.form.teamMembers)) {
				this.$set(this.form, 'teamMembers', [])
			}
			if (!this.form.teamMembers.find(m => m.identifier === this.selectedUser)) {
				this.form.teamMembers.push({ type: 'user', identifier: this.selectedUser })
			}
			this.selectedUser = null
		},
		removeProjectUser(index) {
			this.form.teamMembers.splice(index, 1)
		},
		addPaymentMode() {
			if (!Array.isArray(this.form.paymentModes)) {
				this.$set(this.form, 'paymentModes', [])
			}
			this.form.paymentModes.push({ type: '', description: '', detail: '' })
		},
		removePaymentMode(index) {
			this.form.paymentModes.splice(index, 1)
		},
		submit() {
			const payload = { ...this.form }
			const dateFields = this.fields.filter(f => f.type === 'date')
			for (const field of dateFields) {
				const value = payload[field.key]
				if (!value && field.required) {
					alert(t('expenses', '{field} is required', { field: field.label }))
					return
				}
				if (value && !isValidDate(value)) {
					alert(t('expenses', '{field} is not a valid date', { field: field.label }))
					return
				}
			}

			if (this.entityType === 'invoice') {
				if (this.showConversion) {
					if (!this.form.exchangeRate) {
						alert(t('expenses', 'Exchange rate is required when currency differs from project currency'))
						return
					}
					payload.exchangeRate = parseFloat(this.form.exchangeRate)
					payload.convertedAmount = this.convertedAmount
				} else {
					payload.exchangeRate = null
					payload.convertedAmount = null
				}
			}

			const numberFields = this.fields.filter(f => f.type === 'number')
			for (const field of numberFields) {
				if (payload[field.key] !== undefined && payload[field.key] !== null && payload[field.key] !== '') {
					payload[field.key] = parseFloat(payload[field.key])
				} else {
					payload[field.key] = null
				}
			}

			if (this.entityType === 'project' && this.selectedUser) {
				this.addProjectUser()
			}

			this.$emit('submit', payload)
		},
	},
}
</script>

<style scoped>
.exp-entity-form {
	display: flex;
	flex-direction: column;
	gap: 20px;
	position: relative;
}

.exp-entity-form__field {
	display: flex;
	flex-direction: column;
	gap: 6px;
}

.exp-entity-form__field label {
	font-size: 14px;
	font-weight: 600;
	color: var(--color-text-maxcontrast);
}

.exp-entity-form__required {
	color: #e9322d;
}

.exp-entity-form__loading {
	position: absolute;
	inset: 0;
	background: var(--color-main-background);
	opacity: 0.8;
	display: flex;
	align-items: center;
	justify-content: center;
	z-index: 10;
}

.exp-entity-form__conversion {
	padding: 12px;
	background: var(--color-background-dark);
	border-radius: var(--border-radius-large);
	display: flex;
	align-items: center;
	gap: 8px;
}

.exp-entity-form__conversion-label {
	color: var(--color-text-maxcontrast);
}

.exp-entity-form__conversion-currency {
	color: var(--color-text-maxcontrast);
	font-size: 12px;
}

.exp-entity-form__payment-modes {
	display: flex;
	flex-direction: column;
	gap: 12px;
	margin-top: 8px;
}

.exp-entity-form__payment-modes h4 {
	margin: 0;
	font-size: 14px;
	font-weight: 600;
}

.exp-entity-form__payment-mode {
	display: flex;
	flex-direction: column;
	gap: 8px;
	padding: 12px;
	background: var(--color-background-dark);
	border-radius: var(--border-radius-large);
}

.exp-entity-form__team {
	display: flex;
	flex-direction: column;
	gap: 12px;
	margin-top: 8px;
}

.exp-entity-form__team h4 {
	margin: 0;
	font-size: 14px;
	font-weight: 600;
}

.exp-entity-form__user-add {
	display: flex;
	gap: 8px;
	align-items: flex-start;
}

.exp-entity-form__user-add .v-select {
	flex: 1;
}

.exp-entity-form__team-list {
	display: flex;
	flex-direction: column;
	gap: 8px;
}

.exp-entity-form__team-member {
	display: flex;
	align-items: center;
	justify-content: space-between;
	padding: 8px 12px;
	background: var(--color-background-dark);
	border-radius: var(--border-radius-large);
}

.exp-entity-form__remove-btn {
	color: #e9322d;
	background: transparent;
	border: none;
	font-size: 18px;
	font-weight: bold;
	cursor: pointer;
}
</style>
