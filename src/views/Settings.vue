<template>
	<div class="exp-view">
		<header class="exp-view__header">
			<h1>{{ t('expenses', 'Settings') }}</h1>
		</header>
		<div class="exp-form">
			<div class="exp-form__field">
				<label for="groupFolderId">{{ t('expenses', 'Storage Group Folder') }}</label>
				<select
					id="groupFolderId"
					v-model="form.groupFolderId"
					class="exp-form__select"
					@change="saveGroupFolderId">
					<option value="">{{ t('expenses', '— Select a folder —') }}</option>
					<option v-for="folder in settingsStore.groupFolders" :key="folder.id" :value="folder.id">
						{{ folder.name }}
					</option>
				</select>
				<p class="exp-form__hint">
					{{ t('expenses', 'Selected folder: {folder}', { folder: selectedFolderName }) }}
				</p>
				<p class="exp-form__hint">
					{{ t('expenses', 'Invoice files and attachments will be stored inside this Group Folder') }}
				</p>
			</div>
			<div class="exp-form__field">
				<label>{{ t('expenses', 'OCR Provider') }}</label>
				<NcSelect
					v-model="form.ocrProvider"
					:options="ocrOptions"
					option-label="label"
					option-value="value" />
			</div>
			<div class="exp-form__field">
				<label>{{ t('expenses', 'Cloud API Key') }}</label>
				<NcTextField v-model="form.ocrCloudApiKey" type="password" />
			</div>
			<div class="exp-form__field">
				<label>{{ t('expenses', 'Enabled Currencies (comma-separated)') }}</label>
				<NcTextField v-model="form.enabledCurrencies" />
			</div>
			<NcButton type="primary" @click="save">
				{{ t('expenses', 'Save Settings') }}
			</NcButton>
		</div>
	</div>
</template>

<script>
import { NcButton, NcTextField, NcSelect } from '@nextcloud/vue'
import { useAuthStore, useSettingsStore } from '../stores'
import { translate as t } from '@nextcloud/l10n'

export default {
	name: 'Settings',
	components: { NcButton, NcTextField, NcSelect },
	setup() {
		return { authStore: useAuthStore(), settingsStore: useSettingsStore(), t }
	},
	data() {
		return {
			form: {
				groupFolderId: '',
				ocrProvider: 'tesseract',
				ocrCloudApiKey: '',
				enabledCurrencies: 'EUR,USD,GBP,AED',
			},
			ocrOptions: [
				{ value: 'tesseract', label: t('expenses', 'Local Tesseract') },
				{ value: 'cloud', label: t('expenses', 'Cloud API') },
			],
		}
	},
	computed: {
		selectedFolderName() {
			const folder = this.settingsStore.groupFolders.find(f => f.id === this.form.groupFolderId)
			return folder?.name || this.form.groupFolderId || ''
		},
	},
	async mounted() {
		await this.authStore.fetchMe()
		if (!this.authStore.isAdmin) {
			this.$router.replace({ name: 'dashboard' })
			return
		}
		await Promise.all([this.settingsStore.fetch(), this.settingsStore.fetchGroupFolders()])
		this.form = {
			...this.settingsStore.settings,
			groupFolderId: this.settingsStore.settings.groupFolderId || '',
		}
	},
	methods: {
		async saveGroupFolderId() {
			const previousFolderId = this.settingsStore.settings.groupFolderId
			try {
				await this.settingsStore.save({ groupFolderId: this.form.groupFolderId })
			} catch (err) {
				this.form.groupFolderId = previousFolderId || ''
				console.error(err)
				alert(err.message)
			}
		},
		async save() {
			await this.settingsStore.save(this.form)
		},
	},
}
</script>

<style scoped>
.exp-view {
	padding: 16px;
}
.exp-view__header {
	margin-bottom: 16px;
}
.exp-view__header h1 {
	margin: 0;
}
.exp-form {
	max-width: 500px;
	display: flex;
	flex-direction: column;
	gap: 16px;
}
.exp-form__field {
	display: flex;
	flex-direction: column;
	gap: 4px;
}
.exp-form__select {
	width: 100%;
	max-width: 300px;
	padding: 6px 10px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	font-size: 13px;
	background: var(--color-main-background);
	color: var(--color-main-text);
}
.exp-form__hint {
	margin: 4px 0 0;
	font-size: 12px;
	color: var(--color-text-maxcontrast);
}
</style>
