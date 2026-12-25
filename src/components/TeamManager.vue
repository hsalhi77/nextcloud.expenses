<template>
	<div class="exp-team">
		<h3>{{ t('expenses', 'Team Members') }}</h3>
		<EntityTable
			:columns="columns"
			:items="members"
			:actions="[{ name: 'remove', label: t('expenses', 'Remove') }]"
			:empty-text="t('expenses', 'No team members')"
			@action="$emit('remove', $event.item.id)" />
		<div class="exp-team__add">
			<NcSelect
				v-model="newMemberType"
				:options="[{ value: 'user', label: t('expenses', 'User') }, { value: 'group', label: t('expenses', 'Group') }]"
				option-label="label"
				option-value="value" />
			<NcTextField v-model="newMemberIdentifier" :label="t('expenses', 'Identifier')" />
			<NcButton type="primary" @click="add">{{ t('expenses', 'Add') }}</NcButton>
		</div>
	</div>
</template>

<script>
import { NcButton, NcTextField, NcSelect } from '@nextcloud/vue'
import EntityTable from './EntityTable.vue'

export default {
	name: 'TeamManager',
	components: { NcButton, NcTextField, NcSelect, EntityTable },
	props: {
		members: { type: Array, default: () => [] },
	},
	emits: ['add', 'remove'],
	data() {
		return {
			newMemberType: 'user',
			newMemberIdentifier: '',
			columns: [
				{ key: 'type', label: this.t('expenses', 'Type') },
				{ key: 'identifier', label: this.t('expenses', 'Identifier') },
			],
		}
	},
	methods: {
		add() {
			this.$emit('add', { type: this.newMemberType, identifier: this.newMemberIdentifier })
			this.newMemberIdentifier = ''
		},
	},
}
</script>

<style scoped>
.exp-team {
	margin-top: 16px;
}
.exp-team__add {
	display: flex;
	gap: 12px;
	align-items: flex-end;
	margin-top: 16px;
}
</style>
