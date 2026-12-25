<template>
	<transition name="slide">
		<div class="exp-slide-panel-overlay" @click="ui.closeSlidePanel">
			<aside class="exp-slide-panel" role="dialog" aria-modal="true" @click.stop>
				<header class="exp-slide-panel__header">
					<h2>{{ title }}</h2>
					<NcButton type="tertiary" :aria-label="t('expenses', 'Close panel')" @click="ui.closeSlidePanel">
						<template #icon>
							<CloseIcon :size="20" />
						</template>
					</NcButton>
				</header>
				<div class="exp-slide-panel__content">
					<EntityForm
						v-if="ui.slidePanelMode === 'add' || ui.slidePanelMode === 'edit'"
						ref="entityForm"
						:mode="ui.slidePanelMode"
						:entity-type="ui.slidePanelEntityType"
						:entity="ui.slidePanelEntity"
						@submit="onSubmit" />
					<UploadInvoice
						v-else-if="ui.slidePanelMode === 'upload'"
						ref="uploadForm"
						in-panel
						@save="onUploadSave" />
					<EntityDetail
						v-else
						:entity-type="ui.slidePanelEntityType"
						:entity-id="ui.slidePanelEntityId" />
				</div>
				<div v-if="ui.slidePanelMode === 'add' || ui.slidePanelMode === 'edit' || ui.slidePanelMode === 'upload'" class="exp-slide-panel__footer">
					<NcButton type="secondary" @click="ui.closeSlidePanel">
						{{ t('expenses', 'Cancel') }}
					</NcButton>
					<NcButton type="primary" @click="submitForm">
						{{ submitLabel }}
					</NcButton>
				</div>
			</aside>
		</div>
	</transition>
</template>

<script>
import { NcButton } from '@nextcloud/vue'
import CloseIcon from 'vue-material-design-icons/Close.vue'
import EntityForm from './EntityForm.vue'
import EntityDetail from './EntityDetail.vue'
import UploadInvoice from './UploadInvoice.vue'
import { useUiStore } from '../stores/ui.js'
import { useProjectsStore, usePeriodsStore, useInvoicesStore } from '../stores/index.js'
import { getTeam, addTeamMember } from '../services/api.js'
import { translate as t } from '@nextcloud/l10n'

export default {
	name: 'SlidePanel',
	components: {
		NcButton,
		CloseIcon,
		EntityForm,
		EntityDetail,
		UploadInvoice,
	},
	setup() {
		const ui = useUiStore()
		const projectsStore = useProjectsStore()
		const periodsStore = usePeriodsStore()
		const invoicesStore = useInvoicesStore()
		return { ui, projectsStore, periodsStore, invoicesStore, t }
	},
	computed: {
		title() {
			const type = this.ui.slidePanelEntityType
			const mode = this.ui.slidePanelMode
			const typeLabel = t('expenses', type)
			if (mode === 'upload') return t('expenses', 'Upload {type}', { type: typeLabel })
			if (mode === 'add') return t('expenses', 'Add {type}', { type: typeLabel })
			if (mode === 'edit') return t('expenses', 'Edit {type}', { type: typeLabel })
			return t('expenses', 'Details')
		},
		submitLabel() {
			if (this.ui.slidePanelMode === 'upload') {
				return t('expenses', 'Upload')
			}
			return this.ui.slidePanelMode === 'add' ? t('expenses', 'Create') : t('expenses', 'Save Changes')
		},
	},
	methods: {
		submitForm() {
			if (this.ui.slidePanelMode === 'upload' && this.$refs.uploadForm) {
				this.$refs.uploadForm.submit()
			} else if (this.$refs.entityForm) {
				this.$refs.entityForm.submit()
			}
		},
		async onSubmit(payload) {
			try {
				if (this.ui.slidePanelEntityType === 'project') {
					const { teamMembers, ...projectPayload } = payload
					const project = this.ui.slidePanelMode === 'add'
						? await this.projectsStore.create(projectPayload)
						: await this.projectsStore.update(this.ui.slidePanelEntity.id, projectPayload)
					if (teamMembers && teamMembers.length) {
						const existing = await getTeam(project.id)
						const existingIds = new Set(existing.map(m => m.identifier))
						for (const member of teamMembers) {
							if (!existingIds.has(member.identifier)) {
								await addTeamMember(project.id, member)
							}
						}
					}
				} else if (this.ui.slidePanelEntityType === 'period') {
				if (this.ui.slidePanelMode === 'add') {
					const period = await this.periodsStore.create(payload)
					this.ui.closeSlidePanel()
					this.$router.push({ name: 'periods' })
					this.ui.openSlidePanel({ mode: 'detail', entityType: 'period', entityId: period.id })
					return
				} else {
					await this.periodsStore.update(this.ui.slidePanelEntity.id, payload)
				}
			} else if (this.ui.slidePanelEntityType === 'invoice') {
					if (this.ui.slidePanelMode === 'add') {
						await this.invoicesStore.create(payload)
					} else {
						await this.invoicesStore.update(this.ui.slidePanelEntity.id, payload)
					}
				}
				this.ui.closeSlidePanel()
			} catch (err) {
				console.error(err)
				alert(err.message)
			}
		},
		async onUploadSave(payload, file) {
			if (!file) {
				alert(t('expenses', 'Please select an invoice image'))
				return
			}
			try {
				await this.invoicesStore.create(payload, file)
				this.ui.closeSlidePanel()
				this.invoicesStore.fetchAll()
			} catch (err) {
				console.error(err)
				alert(err.message)
			}
		},
	},
}
</script>

<style scoped>
.exp-slide-panel-overlay {
	position: fixed;
	top: 0;
	left: 0;
	right: 0;
	bottom: 0;
	z-index: 9998;
	background: rgba(0, 0, 0, 0.2);
}

.exp-slide-panel {
	position: fixed;
	top: 50px;
	right: 0;
	bottom: 0;
	width: min(420px, 100vw);
	max-width: 100vw;
	background: var(--color-main-background);
	border-left: 1px solid var(--color-border);
	box-shadow: var(--color-box-shadow);
	z-index: 9999;
	display: flex;
	flex-direction: column;
}

.exp-slide-panel__header {
	flex-shrink: 0;
	height: 44px;
	display: flex;
	align-items: center;
	justify-content: flex-end;
	padding: 0 12px;
}

.exp-slide-panel__header h2 {
	display: none;
}

.exp-slide-panel__content {
	flex: 1;
	min-height: 0;
	overflow-y: auto;
	padding: 4px 16px 16px;
}

.exp-slide-panel__footer {
	flex-shrink: 0;
	height: 48px;
	display: flex;
	align-items: center;
	justify-content: flex-end;
	gap: 8px;
	padding: 12px 16px;
	border-top: 1px solid var(--color-border);
	background: var(--color-main-background);
}

.slide-enter-active,
.slide-leave-active {
	transition: transform 0.25s cubic-bezier(0.4, 0, 0.2, 1);
}

.slide-enter,
.slide-leave-to {
	transform: translateX(100%);
}
</style>
