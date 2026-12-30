<!--
  - SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
  <NcDialog
    :open="!!run"
    :name="t('verein', 'Hand over to Vereinsbuchhaltung')"
    size="large"
    @update:open="(v) => { if (!v) close() }"
  >
    <div v-if="run" class="handover" @keydown.esc="close">
      <p>{{ t('verein', 'The bank statement will show this collection as one credit. Hand over how it is made up, and the bookkeeper in Vereinsbuchhaltung finds it under “To assign” and splits the credit with one click. Nothing is booked automatically. The proposals are sent with your Nextcloud account, so it needs the bookkeeper role there.') }}</p>
      <p v-if="loadError" class="warning-text">{{ loadError }}</p>
      <table v-else class="grid">
        <thead>
          <tr>
            <th>{{ t('verein', 'Collection date') }}</th>
            <th>{{ t('verein', 'Fee') }}</th>
            <th>{{ t('verein', 'Amount') }}</th>
            <th>{{ t('verein', 'Account in Vereinsbuchhaltung') }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(b, i) in run.bookings" :key="i">
            <td>{{ formatDate(b.collectionDate) }}</td>
            <td>{{ label(b) }}<small> ({{ b.count }})</small></td>
            <td>{{ formatMoney(b.cents / 100) }}</td>
            <td>
              <select v-model="chosen[key(b)]" class="form-input" :aria-label="t('verein', 'Account in Vereinsbuchhaltung')">
                <option :value="0">{{ t('verein', '– choose later –') }}</option>
                <option v-for="a in accounts" :key="a.id" :value="a.id">{{ a.number }} {{ a.name }}</option>
              </select>
            </td>
          </tr>
        </tbody>
      </table>
      <p class="hint">{{ t('verein', 'The chip “Split as proposed” only appears when every part has an account; otherwise the bookkeeper books by hand. Handing over again replaces the open proposals of this collection.') }}</p>
    </div>
    <template #actions>
      <NcButton variant="tertiary" :disabled="busy" @click="close">{{ t('verein', 'Cancel') }}</NcButton>
      <NcButton variant="primary" :disabled="busy || !!loadError" @click="send">{{ t('verein', 'Hand over') }}</NcButton>
    </template>
  </NcDialog>
</template>

<script>
import axios from '@nextcloud/axios'
import { showSuccess, showError } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import { t } from '@nextcloud/l10n'
import { absoluteUrl } from '../absoluteUrl'
import { formatMoney, formatDate } from '../format'
import { clubState } from '../store/club'

const CAPABILITIES = '/ocs/v2.php/cloud/capabilities?format=json'

/** Nextcloud's webroot (the app root is "<webroot>/index.php" without pretty URLs). */
function webroot() {
  return absoluteUrl('/').replace(/\/$/, '').replace(/\/index\.php$/, '')
}

/** The interface of the Vereinsbuchhaltung for booking proposals, or null if that app is not there. */
export async function bookkeepingEndpoint() {
  try {
    const res = await axios.get(webroot() + CAPABILITIES)
    const proposals = res.data?.ocs?.data?.capabilities?.vereinsbuchhaltung?.proposals
    if (!proposals || proposals.apiVersion !== 1 || !proposals.endpoint) return null
    const base = String(proposals.endpoint)
    const root = webroot()
    return root && !base.startsWith(root + '/') ? root + base : base
  } catch (e) {
    return null
  }
}

export default {
  name: 'BookkeepingHandover',
  components: { NcButton, NcDialog },
  props: {
    /** a collection with its `bookings`, null = closed */
    run: { type: Object, default: null },
    endpoint: { type: String, default: '' }
  },
  emits: ['close'],
  data() {
    return { accounts: [], chosen: {}, loadError: '', busy: false }
  },
  watch: {
    run: {
      immediate: true,
      handler(run) {
        if (run) this.load()
      }
    }
  },
  methods: {
    t,
    formatMoney,
    formatDate,
    storageKey() {
      return 'verein.bookkeepingAccounts.' + clubState.currentId
    },
    key(b) {
      return b.kind + '|' + b.category
    },
    label(b) {
      const kind = { fee: t('verein', 'Membership fee'), group: t('verein', 'Group fee'), admission: t('verein', 'Admission fee'), other: t('verein', 'Other fee') }[b.kind] || b.kind
      return b.category ? kind + ' – ' + b.category : kind
    },
    async load() {
      this.loadError = ''
      this.accounts = []
      let remembered = {}
      try {
        remembered = JSON.parse(window.localStorage.getItem(this.storageKey()) || '{}')
      } catch (e) {
        remembered = {}
      }
      try {
        const res = await axios.get(this.endpoint + '/accounts?format=json')
        this.accounts = (res.data?.ocs?.data || []).filter(a => a.type === 'income')
      } catch (error) {
        this.loadError = error.response?.status === 403
          ? t('verein', 'Your account has no role in Vereinsbuchhaltung. Ask the administrator there to give it the bookkeeper role.')
          : t('verein', 'Vereinsbuchhaltung could not be reached.')
        return
      }
      const chosen = {}
      for (const b of this.run.bookings || []) {
        const id = remembered[this.key(b)]
        chosen[this.key(b)] = this.accounts.some(a => a.id === id) ? id : 0
      }
      this.chosen = chosen
    },
    close() {
      if (!this.busy) this.$emit('close')
    },
    async send() {
      this.busy = true
      let done = 0
      try {
        const bookings = this.run.bookings || []
        for (let i = 0; i < bookings.length; i++) {
          const b = bookings[i]
          const accountId = this.chosen[this.key(b)] || null
          await axios.post(this.endpoint + '/proposals?format=json', {
            // stable per collection and part, so a repeated handover replaces instead of doubling
            externalRef: 'verein:sepa:' + this.run.msgId + ':' + (i + 1),
            date: b.collectionDate,
            amountCents: b.cents,
            description: t('verein', '{fee}, direct debit of {date}', { fee: this.label(b), date: b.collectionDate }).slice(0, 255),
            accountId,
            group: this.run.msgId,
            source: 'Vereinsverwaltung'
          })
          done++
        }
        try {
          const remembered = {}
          for (const [k, v] of Object.entries(this.chosen)) if (v) remembered[k] = v
          window.localStorage.setItem(this.storageKey(), JSON.stringify(remembered))
        } catch (e) {
          // no storage: the choice just is not remembered
        }
        showSuccess(t('verein', 'Handed over to Vereinsbuchhaltung'))
        this.$emit('close')
      } catch (error) {
        const status = error.response?.status
        const reason = {
          403: t('verein', 'Your account needs the bookkeeper role in Vereinsbuchhaltung.'),
          423: t('verein', 'The date lies in a closed financial year in Vereinsbuchhaltung.'),
          429: t('verein', 'Vereinsbuchhaltung already has too many open proposals.')
        }[status] || error.response?.data?.ocs?.meta?.message || t('verein', 'Vereinsbuchhaltung refused the proposal.')
        showError(done > 0
          ? t('verein', 'Only {done} of {total} proposals were handed over. {reason}', { done, total: (this.run.bookings || []).length, reason })
          : reason)
      } finally {
        this.busy = false
      }
    }
  }
}
</script>

<style scoped>
.handover .grid { width: 100%; border-collapse: collapse; }
.handover .grid th,
.handover .grid td { padding: 6px 8px; text-align: left; vertical-align: middle; }
.handover select { width: 100%; min-width: 12em; }
.handover { overflow-x: auto; }
</style>
