<!--
  - SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
  <div class="card">
    <h3>{{ t('verein', 'Online payment (Mollie)') }}</h3>
    <p class="hint">
      {{ t('verein', 'Enter the API key of the club’s own Mollie account; you find it in the Mollie dashboard under Developers. A test key (test_…) works without real money. The key is stored encrypted, never shown again and not part of backups: after restoring one, enter it again.') }}
    </p>
    <p v-if="status?.configured">
      {{ t('verein', 'Connected to the Mollie profile “{name}”', { name: status.profile }) }}
      <span class="badge">{{ status.mode === 'live' ? t('verein', 'live') : t('verein', 'test mode') }}</span>
    </p>
    <p v-else-if="status">{{ t('verein', 'No API key set yet.') }}</p>
    <form @submit.prevent="save">
      <NcPasswordField v-model="apiKey" :label="t('verein', 'Mollie API key')" autocomplete="off" required />
      <div class="actions">
        <NcButton type="submit" variant="primary" :disabled="busy || !apiKey.trim()">{{ t('verein', 'Check and save') }}</NcButton>
        <NcButton v-if="status?.configured" type="button" variant="tertiary" :disabled="busy" @click="remove">{{ t('verein', 'Remove key') }}</NcButton>
      </div>
    </form>
  </div>
</template>

<script>
import { ref, onMounted } from 'vue'
import { showSuccess, showError } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcPasswordField from '@nextcloud/vue/components/NcPasswordField'
import { api } from '../api'
import { confirmAction } from '../confirm'
import { extractErrorMessage } from '../errorMessage'

export default {
  name: 'MollieKey',
  components: { NcButton, NcPasswordField },
  props: { clubId: { type: Number, required: true } },
  setup(props) {
    const url = `clubs/${props.clubId}/mollie`
    const status = ref(null)
    const apiKey = ref('')
    const busy = ref(false)

    const run = async (request, okMessage) => {
      busy.value = true
      try {
        status.value = (await request()).data.data
        apiKey.value = ''
        if (okMessage) showSuccess(okMessage)
      } catch (error) {
        showError(extractErrorMessage(error, t('verein', 'Action failed')))
      } finally {
        busy.value = false
      }
    }
    onMounted(() => run(() => api.get(url)))

    const save = () => run(() => api.put(url, { apiKey: apiKey.value }), t('verein', 'Mollie API key saved'))
    const remove = async () => {
      if (!(await confirmAction(t('verein', 'Remove Mollie API key'), t('verein', 'Remove the Mollie API key of this club?'), { labelConfirm: t('verein', 'Remove key'), severity: 'error' }))) return
      await run(() => api.delete(url), t('verein', 'Mollie API key removed'))
    }

    return { t, status, apiKey, busy, save, remove }
  }
}
</script>

<style scoped>
.card {
  background: var(--color-main-background);
  border: 1px solid var(--color-border);
  border-radius: 12px;
  padding: 20px;
}
.card h3 { margin-top: 0; }
.hint { color: var(--color-text-maxcontrast); }
.actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 12px; }
.badge {
  background: var(--color-primary-element);
  color: var(--color-primary-element-text);
  border-radius: 8px;
  padding: 1px 8px;
  font-size: 12px;
  margin-left: 6px;
}
</style>
