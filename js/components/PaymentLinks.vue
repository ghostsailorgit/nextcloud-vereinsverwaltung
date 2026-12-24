<!--
  - SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
  <div v-if="data" class="payment-links">
    <h2>
      {{ t('verein', 'Online payment (Mollie)') }}
      <span v-if="data.mode === 'test'" class="badge">{{ t('verein', 'test mode') }}</span>
    </h2>

    <div v-if="data.unexpected.length" class="unexpected" role="alert">
      <p class="warning-text">{{ t('verein', 'These payments arrived for fees that were canceled, changed or paid another way. They were not booked. Refund them in Mollie or correct the fee, then mark them as done.') }}</p>
      <ul>
        <li v-for="p in data.unexpected" :key="p.id">
          <span>{{ t('verein', '{amount} for fee no. {id}, payment {payment}', { amount: formatMoney(p.amount), id: p.feeId, payment: p.paymentId }) }}</span>
          <NcButton variant="secondary" :disabled="busy" @click="resolve(p)">{{ t('verein', 'Done') }}</NcButton>
        </li>
      </ul>
    </div>

    <p v-if="!data.configured" class="hint">{{ t('verein', 'To let members pay online, enter the Mollie API key of the club in the “Club” tab.') }}</p>
    <template v-else>
      <p class="hint">
        {{ t('verein', 'Members get an email with a link to pay their fee. Paid fees are marked as paid after a few minutes. While a link is active, its fee is left out of the SEPA export; withdraw the link to collect the fee by direct debit.') }}
      </p>
      <div class="buttons">
        <NcButton variant="primary" :disabled="busy || !selected.length" @click="send">
          {{ selected.length ? n('verein', 'Send payment link for %n fee', 'Send payment links for %n fees', selected.length) : t('verein', 'Send payment links') }}
        </NcButton>
        <NcButton v-if="data.fees.some(f => f.link)" variant="secondary" :disabled="busy" @click="check">{{ t('verein', 'Check for payments now') }}</NcButton>
      </div>

      <details v-if="data.fees.length">
        <summary>{{ t('verein', 'Unpaid fees ({count})', { count: data.fees.length }) }}</summary>
        <div class="table-scroll">
          <table>
            <thead>
              <tr>
                <th><input type="checkbox" :aria-label="t('verein', 'Select all fees without a link')" :checked="allSelected" @change="toggleAll" /></th>
                <th>{{ t('verein', 'Member') }}</th>
                <th>{{ t('verein', 'Fee') }}</th>
                <th class="num">{{ t('verein', 'Amount') }}</th>
                <th>{{ t('verein', 'Due on') }}</th>
                <th>{{ t('verein', 'Payment link') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="f in data.fees" :key="f.feeId">
                <td><input v-model="selected" type="checkbox" :value="f.feeId" :disabled="!!f.reason" :aria-label="t('verein', 'Select the fee of {name}', { name: f.name })" /></td>
                <td>{{ f.name }}</td>
                <td>{{ f.description || '–' }}</td>
                <td class="num">{{ formatMoney(f.amount) }}</td>
                <td>{{ formatDate(f.dueDate) }}</td>
                <td>
                  <div v-if="f.link" class="link">
                    <span>{{ f.link.url ? t('verein', 'created on {date}', { date: formatDate(f.link.createdAt.slice(0, 10)) }) : t('verein', 'being withdrawn') }}</span>
                    <span v-if="f.link.failedAt" class="hint">{{ t('verein', 'payment attempt on {date} not completed', { date: formatDate(f.link.failedAt) }) }}</span>
                    <NcButton v-if="f.link.url" variant="tertiary" :disabled="busy" :aria-label="t('verein', 'Withdraw the payment link of {name}', { name: f.name })" @click="withdraw(f)">{{ t('verein', 'Withdraw') }}</NcButton>
                  </div>
                  <span v-else class="hint">{{ f.reason || '–' }}</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </details>

      <div v-if="failed.length" class="failed">
        <p class="warning-text">{{ t('verein', 'No link was sent for these fees:') }}</p>
        <ul><li v-for="f in failed" :key="f.feeId">{{ f.name || t('verein', 'Fee no. {id}', { id: f.feeId }) }}: {{ f.reason }}</li></ul>
      </div>
    </template>
  </div>
</template>

<script>
import { ref, computed, watch } from 'vue'
import { showSuccess, showError } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import { t, n } from '@nextcloud/l10n'
import { formatMoney, formatDate } from '../format'
import { api } from '../api'
import { confirmAction } from '../confirm'
import { extractErrorMessage } from '../errorMessage'

// each fee is a request to Mollie, so a long list is sent in parts
const BATCH = 20

export default {
  name: 'PaymentLinks',
  components: { NcButton },
  props: { fees: { type: Array, required: true } },
  emits: ['done'],
  setup(props, { emit }) {
    const data = ref(null)
    const selected = ref([])
    const failed = ref([])
    const busy = ref(false)

    const load = async () => {
      try {
        data.value = (await api.get('payment-links')).data
        const selectable = new Set(data.value.fees.filter(f => !f.reason).map(f => f.feeId))
        selected.value = selected.value.filter(id => selectable.has(id))
      } catch (error) {
        showError(extractErrorMessage(error, t('verein', 'The payment links could not be loaded')))
      }
    }
    // the parent replaces the list whenever a fee may have changed
    watch(() => props.fees, load, { immediate: true })

    const withoutLink = computed(() => data.value.fees.filter(f => !f.reason && !f.link).map(f => f.feeId))
    const allSelected = computed(() => withoutLink.value.length > 0 && withoutLink.value.every(id => selected.value.includes(id)))
    const toggleAll = (event) => { selected.value = event.target.checked ? [...withoutLink.value] : [] }

    const run = async (action) => {
      busy.value = true
      try {
        await action()
      } catch (error) {
        showError(extractErrorMessage(error, t('verein', 'Action failed')))
      } finally {
        busy.value = false
        emit('done')
      }
    }

    const send = async () => {
      const ids = data.value.fees.map(f => f.feeId).filter(id => selected.value.includes(id))
      if (!(await confirmAction(t('verein', 'Send payment links'), n('verein', 'Email a payment link for %n fee? The email is sent right away.', 'Email payment links for %n fees? The emails are sent right away.', ids.length), { labelConfirm: t('verein', 'Send'), severity: 'warning' }))) return
      failed.value = []
      let sent = 0
      await run(async () => {
        for (let i = 0; i < ids.length; i += BATCH) {
          const part = ids.slice(i, i + BATCH)
          const result = (await api.post('payment-links', { feeIds: part.join(',') })).data
          sent += result.sent.length
          failed.value.push(...result.failed)
          selected.value = selected.value.filter(id => !part.includes(id))
        }
      })
      if (sent) showSuccess(n('verein', 'Payment link for %n fee sent', 'Payment links for %n fees sent', sent))
    }
    const check = () => run(() => api.post('payment-links/check'))
    const withdraw = async (fee) => {
      if (!(await confirmAction(t('verein', 'Withdraw payment link'), t('verein', 'Withdraw the payment link of {name}? It can then no longer be used to pay.', { name: fee.name }), { labelConfirm: t('verein', 'Withdraw'), severity: 'warning' }))) return
      await run(() => api.delete(`payment-links/${fee.link.id}`))
    }
    const resolve = (payment) => run(() => api.post(`payment-links/${payment.id}/resolve`))

    return { t, n, formatMoney, formatDate, data, selected, failed, busy, allSelected, toggleAll, send, check, withdraw, resolve }
  }
}
</script>

<style scoped>
.payment-links {
  grid-column: 1 / -1; /* wide table */
  background: var(--color-main-background);
  border: 1px solid var(--color-border);
  border-radius: 12px;
  padding: 20px 24px;
  margin-bottom: 20px;
}
.payment-links h2 { margin-top: 0; font-size: 18px; }
.badge {
  background: var(--color-primary-element);
  color: var(--color-primary-element-text);
  border-radius: 8px;
  padding: 1px 8px;
  font-size: 12px;
  margin-left: 6px;
}
.hint { color: var(--color-text-maxcontrast); }
.warning-text { color: var(--color-error-text, var(--color-error)); }
.buttons { display: flex; flex-wrap: wrap; gap: 8px; margin: 12px 0; }
.link, .unexpected li { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
summary { cursor: pointer; font-weight: 600; margin-bottom: 6px; }
table { width: 100%; border-collapse: collapse; }
th, td { text-align: left; padding: 6px 8px; border-bottom: 1px solid var(--color-border); }
.num { text-align: right; }
</style>
