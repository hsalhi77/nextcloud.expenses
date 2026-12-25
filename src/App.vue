<template>
	<NcContent app-name="expenses" class="app-expenses">
		<NcAppNavigation>
			<template #list>
				<NcAppNavigationItem :to="{ name: 'dashboard' }" :name="t('expenses', 'Dashboard')" :active="isActive('dashboard')">
					<template #icon>
						<ViewDashboardIcon :size="20" />
					</template>
				</NcAppNavigationItem>
				<NcAppNavigationItem :to="{ name: 'projects' }" :name="t('expenses', 'Projects')" :active="isActive('projects')">
					<template #icon>
						<FolderIcon :size="20" />
					</template>
				</NcAppNavigationItem>
				<NcAppNavigationItem :to="{ name: 'periods' }" :name="t('expenses', 'Periods')" :active="isActive('periods')">
					<template #icon>
						<CalendarIcon :size="20" />
					</template>
				</NcAppNavigationItem>
				<NcAppNavigationItem :to="{ name: 'invoices' }" :name="t('expenses', 'Invoices')" :active="isActive('invoices')">
					<template #icon>
						<FileDocumentIcon :size="20" />
					</template>
				</NcAppNavigationItem>
				<NcAppNavigationItem v-if="authStore.isAdmin" :to="{ name: 'settings' }" :name="t('expenses', 'Settings')" :active="isActive('settings')">
					<template #icon>
						<CogIcon :size="20" />
					</template>
				</NcAppNavigationItem>
			</template>
		</NcAppNavigation>
		<NcAppContent>
			<router-view />
			<SlidePanel v-if="ui.slidePanelOpen" />
		</NcAppContent>
	</NcContent>
</template>

<script>
import {
	NcAppContent,
	NcAppNavigation,
	NcAppNavigationItem,
	NcContent,
} from '@nextcloud/vue'
import FolderIcon from 'vue-material-design-icons/Folder.vue'
import CalendarIcon from 'vue-material-design-icons/Calendar.vue'
import FileDocumentIcon from 'vue-material-design-icons/FileDocument.vue'
import CogIcon from 'vue-material-design-icons/Cog.vue'
import ViewDashboardIcon from 'vue-material-design-icons/ViewDashboard.vue'
import SlidePanel from './components/SlidePanel.vue'
import { useAuthStore, useUiStore } from './stores/index.js'
import { translate as t } from '@nextcloud/l10n'

export default {
	name: 'App',
	components: {
		NcAppContent,
		NcAppNavigation,
		NcAppNavigationItem,
		NcContent,
		FolderIcon,
		CalendarIcon,
		FileDocumentIcon,
		CogIcon,
		ViewDashboardIcon,
		SlidePanel,
	},
	setup() {
		const ui = useUiStore()
		const authStore = useAuthStore()
		return { ui, authStore, t }
	},
	mounted() {
		this.authStore.fetchMe()
	},
	methods: {
		isActive(name) {
			return this.$route.name === name
		},
	},
}
</script>

<style scoped>
.app-expenses {
	height: 100%;
}
</style>

<style>
/* Match charity/manger layout: fill below Nextcloud + app headers */
.app-expenses {
	overflow: auto !important;
	height: calc(100vh - 100px) !important;
}
.app-expenses .app-content {
	overflow: visible !important;
}
</style>
