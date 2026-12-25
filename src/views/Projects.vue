<template>
	<div class="exp-view">
		<header class="exp-view__header">
			<h1>{{ t('expenses', 'Projects') }}</h1>
			<NcButton type="primary" @click="openAdd">
				<template #icon>
					<PlusIcon :size="16" />
				</template>
				{{ t('expenses', 'Add Project') }}
			</NcButton>
		</header>

		<div v-if="projectsStore.loading" class="exp-view__loading">
			<NcLoadingIcon :size="32" />
		</div>

		<EntityTable v-else
			:columns="columns"
			:items="projectsStore.items"
			:actions="actions"
			:page-size-options="[10, 20, 50, 100]"
			:default-sort="{ key: 'id', direction: 'desc' }"
			:empty-text="t('expenses', 'No projects')"
			@row-click="openDetail"
			@action="onAction" />
	</div>
</template>

<script>
import { NcButton, NcLoadingIcon } from '@nextcloud/vue'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import EntityTable from '../components/EntityTable.vue'
import { useProjectsStore, useUiStore } from '../stores/index.js'
import { translate as t } from '@nextcloud/l10n'

export default {
	name: 'Projects',
	components: {
		NcButton,
		NcLoadingIcon,
		PlusIcon,
		EntityTable,
	},
	setup() {
		const projectsStore = useProjectsStore()
		const ui = useUiStore()
		return { projectsStore, ui, t }
	},
	data() {
		return {
			actions: [
				{ name: 'addPeriod', label: t('expenses', '[+] Period') },
				{ name: 'edit', label: t('expenses', 'Edit') },
				{ name: 'delete', label: t('expenses', 'Delete') },
			],
		}
	},
	computed: {
		columns() {
			return [
				{ key: 'name', label: t('expenses', 'Name') },
				{ key: 'description', label: t('expenses', 'Description') },
				{ key: 'budget', label: t('expenses', 'Budget'), width: '120px' },
				{ key: 'currency', label: t('expenses', 'Currency'), width: '100px' },
			]
		},
	},
	mounted() {
		this.projectsStore.fetchAll()
	},
	methods: {
		openAdd() {
			this.ui.openSlidePanel({ mode: 'add', entityType: 'project' })
		},
		openDetail(item) {
			this.ui.openSlidePanel({ mode: 'detail', entityType: 'project', entityId: item.id })
		},
		openEdit(item) {
			this.ui.openSlidePanel({ mode: 'edit', entityType: 'project', entity: item })
		},
		openAddPeriod(item) {
			this.ui.openSlidePanel({ mode: 'add', entityType: 'period', entity: { projectId: item.id } })
		},
		onAction({ name, item }) {
			if (name === 'addPeriod') this.openAddPeriod(item)
			if (name === 'edit') this.openEdit(item)
			if (name === 'delete') this.deleteProject(item)
		},
		async deleteProject(item) {
			if (!confirm(t('expenses', 'Are you sure you want to delete this project?'))) return
			try {
				await this.projectsStore.remove(item.id)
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
	margin-bottom: 8px;
}

.exp-view__header h1 {
	margin: 0;
	font-size: 20px;
	font-weight: 700;
}

.exp-view__loading {
	display: flex;
	justify-content: center;
	padding: 48px;
}
</style>
