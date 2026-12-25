<template>
	<div class="exp-view">
		<header class="exp-view__header">
			<h1>{{ t('expenses', 'Periods') }}</h1>
			<NcButton type="primary" @click="openAdd">
				<template #icon>
					<PlusIcon :size="16" />
				</template>
				{{ t('expenses', 'Add Period') }}
			</NcButton>
		</header>

		<div v-if="periodsStore.loading" class="exp-view__loading">
			<NcLoadingIcon :size="32" />
		</div>

		<EntityTable v-else
			:columns="columns"
			:items="periodsStore.items"
			:actions="actions"
			:page-size-options="[10, 20, 50, 100]"
			:default-sort="{ key: 'id', direction: 'desc' }"
			:empty-text="t('expenses', 'No periods')"
			@row-click="openDetail"
			@action="onAction" />
	</div>
</template>

<script>
import { NcButton, NcLoadingIcon } from '@nextcloud/vue'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import EntityTable from '../components/EntityTable.vue'
import { useProjectsStore, usePeriodsStore, useUiStore } from '../stores/index.js'
import { translate as t } from '@nextcloud/l10n'
import { formatDate } from '../utils/date.js'

export default {
	name: 'Periods',
	components: {
		NcButton,
		NcLoadingIcon,
		PlusIcon,
		EntityTable,
	},
	setup() {
		const projectsStore = useProjectsStore()
		const periodsStore = usePeriodsStore()
		const ui = useUiStore()
		return { projectsStore, periodsStore, ui, t }
	},
	data() {
		return {
			actions: [
				{ name: 'edit', label: t('expenses', 'Edit') },
				{ name: 'delete', label: t('expenses', 'Delete') },
			],
		}
	},
	computed: {
		columns() {
			return [
				{ key: 'name', label: t('expenses', 'Name') },
				{ key: 'projectId', label: t('expenses', 'Project'), formatter: this.formatProject },
				{ key: 'startDate', label: t('expenses', 'Start'), formatter: formatDate },
				{ key: 'endDate', label: t('expenses', 'End'), formatter: formatDate },
			]
		},
	},
	mounted() {
		this.periodsStore.fetchAll()
		this.projectsStore.fetchAll()
	},
	methods: {
		formatProject(id) {
			const project = this.projectsStore.byId(id)
			return project?.name || id
		},
		openAdd() {
			this.ui.openSlidePanel({ mode: 'add', entityType: 'period' })
		},
		openDetail(item) {
			this.ui.openSlidePanel({ mode: 'detail', entityType: 'period', entityId: item.id })
		},
		openEdit(item) {
			this.ui.openSlidePanel({ mode: 'edit', entityType: 'period', entity: item })
		},
		onAction({ name, item }) {
			if (name === 'edit') this.openEdit(item)
			if (name === 'delete') this.deletePeriod(item)
		},
		async deletePeriod(item) {
			if (!confirm(t('expenses', 'Are you sure you want to delete this period?'))) return
			try {
				await this.periodsStore.remove(item.id)
			} catch (err) {
				console.error(err)
				alert(err.message)
			}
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
}

.exp-view__header h1 {
	margin: 0;
	font-size: 20px;
	font-weight: 700;
	flex: 1;
}

.exp-view__loading {
	display: flex;
	justify-content: center;
	padding: 48px;
}
</style>
