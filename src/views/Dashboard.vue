<template>
	<div class="exp-view">
		<header class="exp-view__header">
			<h1>{{ t('expenses', 'Dashboard') }}</h1>
			<div class="exp-view__actions">
				<NcButton type="secondary" @click="openUpload">
					{{ t('expenses', 'Upload Invoice') }}
				</NcButton>
				<NcButton type="primary" @click="openAddProject">
					{{ t('expenses', 'Add Project') }}
				</NcButton>
			</div>
		</header>
		<div v-if="loading" class="exp-view__loading">
			<NcLoadingIcon :size="32" />
		</div>
		<div v-else>
			<h2>{{ t('expenses', 'Projects') }}</h2>
			<div class="exp-table exp-project-tree">
				<div class="exp-table__header exp-table__row">
					<div class="exp-table__cell exp-table__cell--toggle" />
					<div class="exp-table__cell">{{ t('expenses', 'Project') }}</div>
					<div class="exp-table__cell exp-table__cell--narrow">{{ t('expenses', 'Currency') }}</div>
					<div class="exp-table__cell exp-table__cell--narrow">{{ t('expenses', 'Total') }}</div>
					<div class="exp-table__cell exp-table__cell--narrow">{{ t('expenses', 'Invoices') }}</div>
				</div>
				<template v-for="project in projects" :key="project.id">
					<div
						class="exp-table__row exp-project-tree__project"
						@click="toggleProject(project.id)">
						<div class="exp-table__cell exp-table__cell--toggle">
							<ChevronRightIcon v-if="!isExpanded(project.id)" :size="18" />
							<ChevronDownIcon v-else :size="18" />
						</div>
						<div class="exp-table__cell">{{ project.name }}</div>
						<div class="exp-table__cell exp-table__cell--narrow">{{ project.currency }}</div>
						<div class="exp-table__cell exp-table__cell--narrow">{{ formatAmount(project.totalAmount) }}</div>
						<div class="exp-table__cell exp-table__cell--narrow">{{ formatInteger(project.invoiceCount) }}</div>
					</div>
					<div v-if="isExpanded(project.id)" class="exp-project-tree__periods">
						<div v-if="!project.recentPeriods || !project.recentPeriods.length" class="exp-project-tree__empty">
							{{ t('expenses', 'No periods') }}
						</div>
						<div
							v-for="period in project.recentPeriods"
							:key="period.id"
							class="exp-project-tree__period">
							<div class="exp-project-tree__period-name">{{ period.name }}</div>
							<div class="exp-project-tree__period-meta">
								<span>{{ t('expenses', '{count} invoices', { count: formatInteger(period.invoiceCount) }) }}</span>
								<span>{{ t('expenses', 'Total: {amount}', { amount: formatAmount(period.totalAmount) }) }}</span>
							</div>
						</div>
					</div>
				</template>
				<div v-if="!projects.length" class="exp-table__empty">
					{{ t('expenses', 'No projects') }}
				</div>
			</div>

			<h2>{{ t('expenses', 'Recent Invoices') }}</h2>
			<EntityTable
				:columns="invoiceColumns"
				:items="recentInvoices"
				:empty-text="t('expenses', 'No invoices')"
				@row-click="goToInvoices" />
		</div>
	</div>
</template>

<script>
import { NcButton, NcLoadingIcon } from '@nextcloud/vue'
import ChevronRightIcon from 'vue-material-design-icons/ChevronRight.vue'
import ChevronDownIcon from 'vue-material-design-icons/ChevronDown.vue'
import EntityTable from '../components/EntityTable.vue'
import { get } from '../services/api.js'
import { formatDate } from '../utils/date.js'
import { formatAmount, formatInteger } from '../utils/number.js'
import { useUiStore } from '../stores/ui.js'

export default {
	name: 'Dashboard',
	components: { NcButton, NcLoadingIcon, EntityTable, ChevronRightIcon, ChevronDownIcon },
	setup() {
		const ui = useUiStore()
		return { ui, t, formatAmount, formatInteger }
	},
	data() {
		return {
			loading: true,
			projects: [],
			recentInvoices: [],
			expandedProjects: {},
			invoiceColumns: [
				{ key: 'invoiceDate', label: this.t('expenses', 'Date'), formatter: formatDate },
				{ key: 'projectName', label: this.t('expenses', 'Project') },
				{ key: 'periodName', label: this.t('expenses', 'Period') },
				{ key: 'invoiceNumber', label: this.t('expenses', 'Invoice #') },
				{ key: 'vendor', label: this.t('expenses', 'Vendor') },
			{ key: 'amount', label: this.t('expenses', 'Net Amount'), formatter: formatAmount },
			{ key: 'vat', label: this.t('expenses', 'VAT / Tax'), formatter: formatAmount },
			{ key: 'total', label: this.t('expenses', 'Total Amount'), formatter: formatAmount },
				{ key: 'currency', label: this.t('expenses', 'Currency') },
			],
		}
	},
	async mounted() {
		await this.loadStats()
	},
	watch: {
		'ui.slidePanelOpen'(open, wasOpen) {
			if (wasOpen && !open) {
				this.loadStats()
			}
		},
	},
	methods: {
		async loadStats() {
			try {
				const stats = await get('/dashboard/stats')
				this.projects = stats.projects || []
				this.recentInvoices = stats.recentInvoices || []
			} catch (err) {
				console.error(err)
			} finally {
				this.loading = false
			}
		},
		openUpload() {
			this.ui.openSlidePanel({ mode: 'upload', entityType: 'invoice' })
		},
		openAddProject() {
			this.ui.openSlidePanel({ mode: 'add', entityType: 'project' })
		},
		goToInvoices() {
			this.$router.push({ name: 'invoices' })
		},
		toggleProject(id) {
			this.$set(this.expandedProjects, id, !this.expandedProjects[id])
		},
		isExpanded(id) {
			return !!this.expandedProjects[id]
		},
	},
}
</script>

<style scoped>
.exp-view {
	padding: 16px;
}
.exp-view__header {
	display: flex;
	align-items: center;
	justify-content: space-between;
	margin-bottom: 16px;
}
.exp-view__header h1 {
	margin: 0;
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
h2 {
	margin-top: 24px;
	font-size: 16px;
}
.exp-project-tree {
	margin-bottom: 16px;
}
.exp-project-tree__project {
	font-weight: 600;
}
.exp-project-tree__periods {
	background: var(--color-background-dark);
	border-bottom: 1px solid var(--color-border);
	padding: 8px 16px 8px 56px;
}
.exp-project-tree__period {
	display: flex;
	justify-content: space-between;
	align-items: center;
	padding: 6px 0;
	border-bottom: 1px solid var(--color-border);
	font-size: 13px;
}
.exp-project-tree__period:last-child {
	border-bottom: none;
}
.exp-project-tree__period-name {
	font-weight: 500;
}
.exp-project-tree__period-meta {
	display: flex;
	gap: 16px;
	color: var(--color-text-maxcontrast);
}
.exp-project-tree__empty {
	padding: 12px 0;
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}
.exp-project-tree {
	width: 100%;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	overflow-x: auto;
}
.exp-project-tree .exp-table__header {
	display: flex;
	align-items: center;
	padding: 2px 16px;
	background: var(--color-background-dark);
	font-weight: 600;
	border-bottom: 1px solid var(--color-border);
}
.exp-project-tree .exp-table__row {
	display: flex;
	align-items: center;
	padding: 2px 16px;
	border-bottom: 1px solid var(--color-border);
	cursor: pointer;
}
.exp-project-tree .exp-table__row:last-child {
	border-bottom: none;
}
.exp-project-tree .exp-table__row:hover {
	background: var(--color-background-hover);
}
.exp-project-tree .exp-table__cell {
	flex: 1;
	padding: 10px 16px;
	min-width: 120px;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}
.exp-project-tree .exp-table__cell:first-child {
	padding-inline-start: 0;
}
.exp-project-tree .exp-table__empty {
	padding: 48px;
	text-align: center;
	color: var(--color-text-maxcontrast);
}
.exp-table__cell--toggle {
	flex: 0 0 28px;
	min-width: 28px;
	padding: 0;
	display: flex;
	align-items: center;
	justify-content: center;
}
.exp-table__cell--narrow {
	flex: 0 0 100px;
	min-width: 100px;
}
</style>
