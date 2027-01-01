<!--
  - SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
  <div class="dunning">
    <h2>{{ t('verein', 'Payment reminders') }}</h2>
    <p class="hint">
      {{ t('verein', 'For unpaid fees past their due date, this creates one letter per person and raises the reminder level: payment reminder → second reminder → final notice. Anyone who received a letter recently is skipped, so the run can safely be repeated. Members with an email address can get their letter by email; everyone else gets it as a PDF to print.') }}
    </p>

    <form class="params" @submit.prevent="preview">
      <label class="field">
        <span>{{ t('verein', 'Overdue by at least (days)') }}</span>
        <input v-model.number="overdueDays" type="number" min="0" max="365" class="form-input" required @input="plan = null" />
      </label>
      <label class="field">
        <span>{{ t('verein', 'Minimum days since the last letter') }}</span>
        <input v-model.number="intervalDays" type="number" min="0" max="365" class="form-input" required @input="plan = null" />
      </label>
      <label class="field">
        <span>{{ t('verein', 'Payment deadline in the letter (days)') }}</span>
        <input v-model.number="deadlineDays" type="number" min="1" max="90" class="form-input" required />
      </label>
      <NcCheckboxRadioSwitch class="by-email" type="checkbox" :model-value="byEmail" @update:model-value="byEmail = $event">
        {{ t('verein', 'Send the letters by email where an email address is known (the rest as PDF)') }}
      </NcCheckboxRadioSwitch>
      <div class="buttons">
        <NcButton type="submit" variant="secondary" :disabled="busy">{{ t('verein', 'Preview') }}</NcButton>
        <NcButton
          type="button"
          variant="primary"
          :disabled="busy || !plan || !plan.included.length"
          @click="run"
        >
          {{ plan && plan.included.length ? n('verein', 'Create %n letter', 'Create %n letters', plan.included.length) : t('verein', 'Create letters') }}
        </NcButton>
        <NcButton v-if="lastFeeIds.length" type="button" variant="tertiary" :disabled="busy" @click="download(lastFeeIds)">
          {{ t('verein', 'Download the last letters again') }}
        </NcButton>
      </div>
    </form>

    <div v-if="plan" class="result">
      <p class="summary">
        {{ n('verein', '%n letter, total {total}', '%n letters, total {total}', plan.included.length, { total: money(plan.total) }) }}
        <span v-if="plan.skipped.length"> · {{ n('verein', '%n skipped', '%n skipped', plan.skipped.length) }}</span>
      </p>
      <p v-if="!plan.hasAccount" class="warning-text">
        {{ t('verein', 'No bank account is set for this club (“Club” tab), so the letters will not include bank details.') }}
      </p>
      <p v-if="byEmail" class="hint">
        {{ n('verein', '%n letter goes out by email, {print} as PDF.', '%n letters go out by email, {print} as PDF.', withEmail, { print: plan.included.length - withEmail }) }}
        {{ t('verein', 'The emails are sent through the mail server set up in Nextcloud (Administration settings → Basic settings).') }}
      </p>
      <p v-if="withoutAddress" class="warning-text">
        {{ n('verein', '%n person without a complete address – their letter cannot be sent by post.', '%n people without a complete address – their letters cannot be sent by post.', withoutAddress) }}
      </p>

      <details v-if="plan.included.length" open>
        <summary>{{ t('verein', 'Who gets a letter') }}</summary>
        <div class="table-scroll">
          <table>
            <thead><tr><th>{{ t('verein', 'Member') }}</th><th>{{ t('verein', 'Letter') }}</th><th>{{ t('verein', 'Delivery') }}</th><th>{{ t('verein', 'Fees') }}</th><th class="num">{{ t('verein', 'Unpaid') }}</th></tr></thead>
            <tbody>
              <tr v-for="e in plan.included" :key="e.memberId">
                <td>{{ e.name }}<span v-if="!e.hasAddress" class="hint"> ({{ t('verein', 'no address') }})</span></td>
                <td>{{ e.levelLabel }}</td>
                <td>{{ byEmail && e.hasEmail ? t('verein', 'Email') : t('verein', 'PDF') }}</td>
                <td>{{ e.fees.map(f => f.period || f.description).join(', ') }}</td>
                <td class="num">{{ money(e.total) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </details>

      <details v-if="plan.skipped.length">
        <summary>{{ t('verein', 'Skipped ({count})', { count: plan.skipped.length }) }}</summary>
        <div class="table-scroll">
          <table>
            <thead><tr><th>{{ t('verein', 'Member') }}</th><th>{{ t('verein', 'Reason') }}</th></tr></thead>
            <tbody>
              <tr v-for="s in plan.skipped" :key="s.memberId"><td>{{ s.name }}</td><td>{{ s.reason }}</td></tr>
            </tbody>
          </table>
        </div>
      </details>
    </div>
  </div>
</template>

<script>
import { ref, computed } from 'vue'
import { showSuccess, showError } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import { t, n } from '@nextcloud/l10n'
import { formatMoney } from '../format'
import { api } from '../api'
import { sendInBatches } from '../batches'
import { confirmAction } from '../confirm'
import { extractErrorMessage } from '../errorMessage'

// same labels as DunningService::levelLabel()
export const DUNNING_LEVELS = {
  1: t('verein', 'Payment reminder'),
  2: t('verein', 'Second reminder'),
  3: t('verein', 'Final notice'),
}

export default {
  name: 'Dunning',
  components: { NcButton, NcCheckboxRadioSwitch },
  emits: ['done'],
  setup(props, { emit }) {
    const overdueDays = ref(14)
    const intervalDays = ref(14)
    const deadlineDays = ref(14)
    const plan = ref(null)
    const busy = ref(false)
    const lastFeeIds = ref([])
    const byEmail = ref(true)

    const params = () => ({ overdueDays: overdueDays.value, intervalDays: intervalDays.value })
    const withEmail = computed(() => plan.value ? plan.value.included.filter(e => e.hasEmail).length : 0)
    // only the letters that go by post need a postal address
    const withoutAddress = computed(() => plan.value ? plan.value.included.filter(e => !e.hasAddress && !(byEmail.value && e.hasEmail)).length : 0)

    const preview = async () => {
      busy.value = true
      try {
        plan.value = (await api.post('dunning/preview', params())).data
      } catch (error) {
        showError(extractErrorMessage(error, t('verein', 'Preview failed')))
      } finally {
        busy.value = false
      }
    }

    const download = async (feeIds) => {
      busy.value = true
      try {
        const response = await api.get('dunning/letters', {
          params: { feeIds: feeIds.join(','), deadlineDays: deadlineDays.value },
          responseType: 'blob'
        })
        const url = URL.createObjectURL(response.data)
        const link = document.createElement('a')
        link.href = url
        // the server names the file in the letters' language and with the local date
        const disposition = response.headers?.['content-disposition'] || ''
        const name = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(disposition)
        link.download = name ? decodeURIComponent(name[1]) : 'letters.pdf'
        document.body.appendChild(link)
        link.click()
        link.remove()
        setTimeout(() => URL.revokeObjectURL(url), 1000)
      } catch (error) {
        let message = t('verein', 'The letters could not be created')
        try {
          message = JSON.parse(await error.response.data.text()).message || message
        } catch (e) {
          // keep the generic message
        }
        showError(message)
      } finally {
        busy.value = false
      }
    }

    const run = async () => {
      if (!plan.value) return
      const count = plan.value.included.length
      const emails = byEmail.value ? withEmail.value : 0
      let question = n('verein', 'Create %n letter? The reminder level of these fees is raised; this cannot be undone automatically.', 'Create %n letters? The reminder level of these fees is raised; this cannot be undone automatically.', count)
      if (emails) question += ' ' + n('verein', '%n of them is sent by email right away.', '%n of them are sent by email right away.', emails)
      if (!(await confirmAction(t('verein', 'Create reminder letters'), question, { labelConfirm: t('verein', 'Create letters'), severity: 'warning' }))) return
      busy.value = true
      let result = null
      try {
        result = (await api.post('dunning', params())).data
      } catch (error) {
        showError(extractErrorMessage(error, t('verein', 'Reminder run failed')))
      } finally {
        busy.value = false
      }
      if (!result) return
      showSuccess(n('verein', '%n letter created', '%n letters created', result.dunned))
      plan.value = null
      emit('done')
      if (!result.feeIds || !result.feeIds.length) return
      lastFeeIds.value = result.feeIds
      let printIds = result.feeIds
      if (emails) {
        printIds = await sendEmails(result.included)
      }
      if (printIds.length) {
        await download(printIds)
      }
    }

    // returns the fee ids whose letters still have to be printed (no address, the email failed or sending broke off)
    const sendEmails = async (letters) => {
      busy.value = true
      const feeIds = (part) => part.flatMap(letter => letter.fees.map(fee => fee.id))
      // whole letters, so that nobody gets several emails
      const { results, rest, unsure, error } = await sendInBatches(letters, async (part) =>
        (await api.post('dunning/send', { feeIds: feeIds(part).join(','), deadlineDays: deadlineDays.value })).data)
      busy.value = false
      const sent = results.reduce((sum, r) => sum + r.sent.length, 0)
      const failed = results.reduce((sum, r) => sum + r.failed.length, 0)
      if (sent) showSuccess(n('verein', '%n letter sent by email', '%n letters sent by email', sent))
      if (failed) {
        showError(n('verein', '%n email could not be sent – the letter is in the PDF instead. The Nextcloud administrator can check the mail server settings and the log.', '%n emails could not be sent – the letters are in the PDF instead. The Nextcloud administrator can check the mail server settings and the log.', failed))
      }
      if (error) {
        let message = t('verein', 'Sending stopped ({reason}). The remaining letters are in the PDF instead.', { reason: extractErrorMessage(error, '') })
        if (unsure) message += ' ' + n('verein', 'For %n of them it is unclear whether the email was sent.', 'For %n of them it is unclear whether the emails were sent.', unsure)
        showError(message)
      }
      return [...results.flatMap(r => r.printFeeIds), ...feeIds(rest)]
    }

    const money = formatMoney

    return { t, n, overdueDays, intervalDays, deadlineDays, plan, busy, lastFeeIds, byEmail, withEmail, withoutAddress, preview, run, download, money }
  }
}
</script>

<style scoped>
.dunning {
  background: var(--color-main-background);
  border: 1px solid var(--color-border);
  border-radius: 12px;
  padding: 20px 24px;
  margin-bottom: 20px;
}
.dunning h2 { margin-top: 0; font-size: 18px; }
.hint { color: var(--color-text-maxcontrast); margin-bottom: 12px; }
.warning-text { color: var(--color-error-text, var(--color-error)); }
.params { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; align-items: end; }
.field { display: flex; flex-direction: column; gap: 4px; }
.by-email { grid-column: 1 / -1; }
.buttons { grid-column: 1 / -1; display: flex; gap: 8px; flex-wrap: wrap; }
.result { margin-top: 16px; }
.summary { font-size: 15px; }
details { margin-top: 8px; }
summary { cursor: pointer; font-weight: 600; margin-bottom: 6px; }
table { width: 100%; border-collapse: collapse; }
th, td { text-align: left; padding: 6px 8px; border-bottom: 1px solid var(--color-border); }
.num { text-align: right; }
</style>
