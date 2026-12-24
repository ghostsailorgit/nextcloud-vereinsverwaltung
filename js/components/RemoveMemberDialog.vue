<!--
  - SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
  <!-- Removing a member with open fees needs the checkbox: the server refuses it otherwise (MemberService::remove()). -->
  <NcDialog
    :open="!!member"
    :name="t('verein', 'Remove from the club')"
    size="normal"
    @update:open="(v) => { if (!v) close() }"
  >
    <!-- NcDialog ignores Escape while an input has the focus, and it starts on the checkbox -->
    <div v-if="member" class="remove-dialog" @keydown.esc="close">
      <p>{{ t('verein', 'Remove {name} from the club? Paid fees stay on record in the fee list; the person remains in other clubs.', { name: fullName }) }}</p>
      <template v-if="openFees > 0">
        <p class="warning-text">{{ n('verein', 'The member has %n open fee.', 'The member has %n open fees.', openFees) }}</p>
        <NcCheckboxRadioSwitch v-model="cancelFees">
          {{ t('verein', 'Cancel the open fees (they are neither collected nor reminded any more)') }}
        </NcCheckboxRadioSwitch>
      </template>
    </div>
    <template #actions>
      <NcButton variant="tertiary" :disabled="busy" @click="close">{{ t('verein', 'Cancel') }}</NcButton>
      <NcButton variant="error" :disabled="!allowed || busy" @click="remove">{{ t('verein', 'Remove') }}</NcButton>
    </template>
  </NcDialog>
</template>

<script>
import { ref, computed, watch } from 'vue'
import { showSuccess, showError } from '@nextcloud/dialogs'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import { t, n } from '@nextcloud/l10n'
import { api } from '../api'
import { extractErrorMessage } from '../errorMessage'

export default {
  name: 'RemoveMemberDialog',
  components: { NcDialog, NcButton, NcCheckboxRadioSwitch },
  props: {
    // the member row to remove; null = dialog closed
    member: { type: Object, default: null }
  },
  emits: ['close', 'done'],
  setup(props, { emit }) {
    // null while the count is loading: nothing can be removed until it is known
    const openFees = ref(null)
    const cancelFees = ref(false)
    const busy = ref(false)
    const fullName = computed(() => [props.member?.firstName, props.member?.name].filter(Boolean).join(' '))
    const allowed = computed(() => openFees.value === 0 || (openFees.value > 0 && cancelFees.value))

    watch(() => props.member, async (member) => {
      openFees.value = null
      cancelFees.value = false
      if (!member) return
      try {
        const response = await api.getMember(member.id)
        if (props.member?.id === member.id) openFees.value = response.data?.data?.openFees ?? 0
      } catch (error) {
        showError(extractErrorMessage(error, t('verein', 'Error loading the member')))
        emit('close')
      }
    }, { immediate: true })

    const close = () => {
      if (!busy.value) emit('close')
    }

    const remove = async () => {
      if (!allowed.value) return
      busy.value = true
      try {
        await api.delete(`members/${props.member.id}` + (cancelFees.value ? '?cancelFees=1' : ''))
        showSuccess(t('verein', 'Member deleted'))
        emit('done', props.member.id)
      } catch (error) {
        showError(extractErrorMessage(error, t('verein', 'Error deleting the member')))
      } finally {
        busy.value = false
      }
    }

    return { t, n, openFees, cancelFees, busy, fullName, allowed, close, remove }
  }
}
</script>

<style scoped>
.remove-dialog { padding: 0 4px 8px; }
.warning-text { color: var(--color-error-text, var(--color-error)); }
</style>
