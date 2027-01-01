<!--
  - SPDX-FileCopyrightText: 2025 Wacken2012 and the nextcloud-verein contributors <https://github.com/Wacken2012/nextcloud-verein>
  - SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
  - SPDX-License-Identifier: AGPL-3.0-only
-->
<template>
  <div class="sepa-export">
    <h2>{{ t('verein', 'SEPA export – {club}', { club: clubName }) }}</h2>

    <div v-if="accounts.length === 0" class="form-container">
      <p>
        {{ t('verein', 'No bank account is set for this club yet. Add the account, BIC and creditor ID in the “Club” tab.') }}
      </p>
    </div>

    <div v-else class="form-container">
      <h3>{{ t('verein', 'SEPA direct debit') }}</h3>
      <form @submit.prevent="generateSepa">
        <div class="form-group">
          <NcSelect
            v-model="accountId"
            :options="accounts"
            :reduce="a => a.id"
            :get-option-label="accountLabel"
            :input-label="t('verein', 'Bank account for the collection')"
            :clearable="false"
          />
        </div>

        <label class="date-field">
          <span>{{ t('verein', 'Collection date (optional)') }}</span>
          <input v-model="collectionDate" type="date" class="form-input" @change="previewData = null" />
          <small class="hint">{{ t('verein', 'Empty: the earliest possible date. Set a date if you announce the collection in advance – the file then uses the same date.') }}</small>
        </label>

        <label class="date-field">
          <span>{{ t('verein', 'File format') }}</span>
          <select v-model="format" class="form-input" @change="rememberFormat">
            <option value="pain.008.001.02">pain.008.001.02</option>
            <option value="pain.008.001.08">pain.008.001.08</option>
          </select>
          <small class="hint">{{ t('verein', 'pain.008.001.02 is accepted by all banks today. Switch to pain.008.001.08 when your bank asks for it; ask your bank which of the two it takes.') }}</small>
        </label>

        <div v-if="selectedAccount" class="creditor-info">
          <p><strong>{{ t('verein', 'Creditor:') }}</strong> {{ clubName }}</p>
          <p><strong>IBAN:</strong> {{ selectedAccount.iban }}</p>
          <p><strong>BIC:</strong> {{ selectedAccount.bic || '–' }}</p>
          <p>
            <strong>{{ t('verein', 'Creditor ID:') }}</strong>{{ ' ' }}
            <span v-if="selectedAccount.creditorId">{{ selectedAccount.creditorId }}</span>
            <span v-else class="missing">{{ t('verein', 'missing – enter it in the “Club” tab') }}</span>
          </p>
        </div>

        <div class="form-buttons">
          <NcButton type="button" variant="secondary" @click="preview">{{ t('verein', 'Preview') }}</NcButton>
          <NcButton type="submit" variant="primary">{{ t('verein', 'Download SEPA XML') }}</NcButton>
        </div>
      </form>
    </div>

    <!-- Exported files: their fees stay "collecting" until marked paid or open again, and no later file contains them -->
    <div v-if="collections.length" class="form-container collections">
      <h3>{{ t('verein', 'Collections') }}</h3>
      <p class="hint">{{ t('verein', 'The fees of an exported file are “in collection” and are not part of any later file. Once the money has arrived, mark them as paid; if the file was not submitted or the bank rejected it, set them to unpaid again.') }}</p>
      <div class="table-scroll">
        <table class="grid">
          <thead>
            <tr>
              <th>{{ t('verein', 'Created') }}</th>
              <th>{{ t('verein', 'Collection date') }}</th>
              <th>{{ t('verein', 'Fees') }}</th>
              <th>{{ t('verein', 'Amount') }}</th>
              <th>{{ t('verein', 'Still in collection') }}</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="c in collections" :key="c.id">
              <td>{{ formatDate(c.createdAt) }}</td>
              <td>{{ formatDate(c.collectionDate) }}</td>
              <td>{{ c.feeCount }}</td>
              <td>{{ formatMoney(c.total) }}</td>
              <td>{{ c.stillCollecting }}</td>
              <td>
                <template v-if="c.stillCollecting && canWriteFees">
                  <NcButton variant="primary" :disabled="marking" @click="closeCollection(c, true)">{{ t('verein', 'Mark as paid') }}</NcButton>
                  <NcButton variant="tertiary" :disabled="marking" @click="closeCollection(c, false)">{{ t('verein', 'Set to unpaid again') }}</NcButton>
                </template>
                <NcButton v-if="bookkeepingEndpoint && c.bookings && c.bookings.length" variant="tertiary" @click="handoverRun = c">{{ t('verein', 'Hand over to Vereinsbuchhaltung') }}</NcButton>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Preview Section -->
    <div v-if="previewData" class="preview-container">
      <h3>{{ t('verein', 'SEPA export preview') }}</h3>
      <div class="preview-summary">
        <p><strong>{{ t('verein', 'Creditor:') }}</strong> {{ previewData.creditorName }}</p>
        <p><strong>IBAN:</strong> {{ previewData.creditorIban }}</p>
        <p><strong>{{ t('verein', 'Number of transactions:') }}</strong> {{ previewData.transactionCount }}</p>
        <p><strong>{{ t('verein', 'Total amount:') }}</strong> {{ formatMoney(previewData.totalAmount) }}</p>
        <p><strong>{{ collectionDate ? t('verein', 'Collection date:') : t('verein', 'Earliest collection date:') }}</strong> {{ formatDate(previewData.collectionDate) }}</p>
        <p>{{ t('verein', 'Fees are never collected before their due date: fees due up to 14 days after the earliest collection date are collected on their due date; later ones remain unpaid until a later export.') }}</p>
        <p>{{ t('verein', 'Names and texts are converted to the SEPA character set (ä → ae, & → +).') }}</p>
      </div>

      <div v-if="previewData.skipped && previewData.skipped.length" class="skipped-warning">
        <strong>{{ t('verein', 'Not included in the export:') }}</strong>
        <ul>
          <li v-for="(s, idx) in previewData.skipped" :key="idx">
            {{ s.memberName }} – {{ formatMoney(s.amount) }}, {{ t('verein', 'due {date}', { date: formatDate(s.dueDate) }) }}
            <em>({{ s.reason }})</em>
          </li>
        </ul>
      </div>

      <!-- optional: nobody has to announce collections this way -->
      <div v-if="previewData.transactions.length" class="notice-box">
        <h4>{{ t('verein', 'Advance notice (optional)') }}</h4>
        <p class="hint">
          {{ t('verein', 'Members must be told the amount and date before a direct debit – usually at least 14 days before, unless a shorter period was agreed (e.g. in the mandate or the statutes). How you do that is up to you: with the fee invoice, in the statutes, on paper – or here by email.') }}
        </p>
        <p v-if="daysUntilCollection < 14" class="warning-text">
          {{ n('verein', 'The collection is in %n day. That is only enough if a shorter notice period was agreed; otherwise choose a later collection date above.', 'The collection is in %n days. That is only enough if a shorter notice period was agreed; otherwise choose a later collection date above.', daysUntilCollection) }}
        </p>
        <div class="form-buttons">
          <NcButton variant="secondary" :disabled="noticeBusy || !membersWithEmail" @click="sendNotice">
            {{ n('verein', 'Send advance notice by email ({count} member)', 'Send advance notice by email ({count} members)', membersWithEmail, { count: membersWithEmail }) }}
          </NcButton>
        </div>
        <div v-if="noticeResult" class="notice-result">
          <p>
            {{ n('verein', '%n advance notice sent for the collection on {date}.', '%n advance notices sent for the collection on {date}.', noticeResult.sent.length, { date: formatDate(noticeResult.collectionDate) }) }}
            {{ t('verein', 'The export uses the same date.') }}
          </p>
          <p v-if="noticeResult.withoutEmail.length || noticeResult.failed.length" class="warning-text">
            {{ t('verein', 'Not notified by email (please inform them another way): {names}', { names: [...noticeResult.withoutEmail, ...noticeResult.failed].map(p => p.name).join(', ') }) }}
          </p>
        </div>
      </div>

      <div v-if="bookingGroups.length" class="notice-box">
        <h4>{{ t('verein', 'Booking summary') }}</h4>
        <p class="hint">{{ t('verein', 'The bank usually shows a collection as one credit per collection date. This summary shows what it is made up of, without names, so you can split it in your bookkeeping.') }}</p>
        <div class="table-scroll">
          <table>
            <thead>
              <tr>
                <th>{{ t('verein', 'Type of fee') }}</th>
                <th>{{ t('verein', 'Fee category') }}</th>
                <th>{{ t('verein', 'Number of fees') }}</th>
                <th>{{ t('verein', 'Amount') }}</th>
              </tr>
            </thead>
            <tbody v-for="group in bookingGroups" :key="group.date">
              <tr v-for="row in group.rows" :key="row.kind + row.category">
                <td>{{ bookingKindLabel(row.kind) }}</td>
                <td>{{ row.category || '–' }}</td>
                <td>{{ row.count }}</td>
                <td>{{ formatMoney(row.cents / 100) }}</td>
              </tr>
              <tr class="booking-total">
                <td colspan="3">{{ t('verein', 'Total of the collection on {date}', { date: formatDate(group.date) }) }}</td>
                <td>{{ formatMoney(group.cents / 100) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <div class="form-buttons">
          <NcButton variant="secondary" @click="downloadBookingSummary">{{ t('verein', 'Download booking summary (CSV)') }}</NcButton>
        </div>
        <p v-if="!previewData.bookkeepingAppEnabled" class="hint bookkeeping-hint">
          {{ t('verein', 'A separate Nextcloud app by another developer is available for bookkeeping:') }}
          <a href="https://apps.nextcloud.com/apps/vereinsbuchhaltung" target="_blank" rel="noopener noreferrer">Vereinsbuchhaltung</a>
        </p>
      </div>

      <h4>{{ t('verein', 'Transactions:') }}</h4>
      <div class="table-scroll">
        <table>
          <thead>
            <tr>
              <th>{{ t('verein', 'Member') }}</th>
              <th>IBAN</th>
              <th>{{ t('verein', 'Mandate') }}</th>
              <th>{{ t('verein', 'Amount') }}</th>
              <th>{{ t('verein', 'Due date') }}</th>
              <th>{{ t('verein', 'Collection date') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(txn, idx) in previewData.transactions" :key="idx">
              <td>{{ txn.memberName }}<small v-if="txn.forMembers && txn.forMembers.length"><br>{{ t('verein', 'for {names}', { names: txn.forMembers.join(', ') }) }}</small></td>
              <td>{{ txn.iban }}</td>
              <td>{{ txn.mandateReference }} ({{ formatDate(txn.mandateDate) }})</td>
              <td>{{ formatMoney(txn.amount) }}</td>
              <td>{{ formatDate(txn.dueDate) }}</td>
              <td>{{ formatDate(txn.collectionDate) }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
    <BookkeepingHandover :run="handoverRun" :endpoint="bookkeepingEndpoint" @close="handoverRun = null" />
  </div>
</template>

<script>
import axios from '@nextcloud/axios'
import { absoluteUrl as generateUrl } from '../absoluteUrl'
import { showSuccess, showError } from '@nextcloud/dialogs'
import { extractErrorMessage } from '../errorMessage'
import { api } from '../api'
import { sendInBatches } from '../batches'
import { confirmAction } from '../confirm'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import BookkeepingHandover, { bookkeepingEndpoint } from './BookkeepingHandover.vue'
import { t, n } from '@nextcloud/l10n'
import { formatMoney, formatDate } from '../format'
import { clubState, currentClub } from '../store/club'

export default {
  name: 'SepaExport',
  components: { NcButton, NcSelect, BookkeepingHandover },
  data() {
    return {
      accountId: null,
      previewData: null,
      collections: [],
      marking: false,
      collectionDate: '',
      format: window.localStorage?.getItem('verein.sepaFormat') === 'pain.008.001.08' ? 'pain.008.001.08' : 'pain.008.001.02',
      handoverRun: null,
      bookkeepingEndpoint: '',
      noticeBusy: false,
      noticeResult: null
    }
  },
  computed: {
    clubName() {
      return currentClub.value?.name || ''
    },
    canWriteFees() {
      return (currentClub.value?.permissions || []).includes('verein.finance.write')
    },
    accounts() {
      return currentClub.value?.accounts || []
    },
    selectedAccount() {
      return this.accounts.find(a => a.id === this.accountId) || null
    },
    membersWithEmail() {
      return this.toNotify.filter(m => m.hasEmail).length
    },
    // without those already notified, so that sending again after a failure reaches nobody twice
    toNotify() {
      const sent = new Set((this.noticeResult?.sent || []).map(m => m.memberId))
      const members = new Map((this.previewData?.transactions || []).map(tx => [tx.memberId, { memberId: tx.memberId, name: tx.memberName, hasEmail: tx.hasEmail }]))
      return [...members.values()].filter(m => !sent.has(m.memberId))
    },
    bookingGroups() {
      const groups = []
      for (const row of this.previewData?.bookings || []) {
        let group = groups[groups.length - 1]
        if (group?.date !== row.collectionDate) {
          group = { date: row.collectionDate, cents: 0, rows: [] }
          groups.push(group)
        }
        group.rows.push(row)
        group.cents += row.cents
      }
      return groups
    },
    daysUntilCollection() {
      if (!this.previewData?.collectionDate) return 0
      const [y, m, d] = this.previewData.collectionDate.split('-').map(Number)
      const today = new Date()
      return Math.round((Date.UTC(y, m - 1, d) - Date.UTC(today.getFullYear(), today.getMonth(), today.getDate())) / 86400000)
    }
  },
  mounted() {
    // Default account comes first (see ClubAccountMapper::findByClub)
    this.accountId = this.accounts[0]?.id ?? null
    this.loadCollections()
    // only offered when the club bookkeeping app is installed and has the interface for proposals (#91)
    bookkeepingEndpoint().then((endpoint) => { this.bookkeepingEndpoint = endpoint || '' })
  },
  methods: {
    t,
    n,
    formatMoney,
    formatDate,
    accountLabel(account) {
      return (account.label ? account.label + ' – ' : '') + account.iban
    },
    bookingKindLabel(kind) {
      return { fee: t('verein', 'Membership fee'), group: t('verein', 'Group fee'), admission: t('verein', 'Admission fee'), other: t('verein', 'Other fee') }[kind]
    },
    async blobErrorMessage(error, fallback) {
      if (error.response?.data instanceof Blob) {
        try {
          return JSON.parse(await error.response.data.text()).message || fallback
        } catch (parseError) {
          return fallback // response wasn't JSON
        }
      }
      return extractErrorMessage(error, fallback)
    },
    async downloadBookingSummary() {
      try {
        const response = await axios.post(generateUrl('/apps/verein/sepa/booking-summary'), this.requestParams(), { responseType: 'blob' })
        const url = window.URL.createObjectURL(new Blob([response.data], { type: 'text/csv' }))
        const a = document.createElement('a')
        a.href = url
        a.download = `booking_summary_${new Date().toISOString().split('T')[0]}.csv`
        a.click()
        window.URL.revokeObjectURL(url)
        showSuccess(t('verein', 'Booking summary downloaded'))
      } catch (error) {
        showError(await this.blobErrorMessage(error, t('verein', 'Error creating the booking summary')))
      }
    },
    requestParams() {
      const params = { clubId: clubState.currentId, accountId: this.accountId }
      if (this.collectionDate) params.collectionDate = this.collectionDate
      return params
    },
    async sendNotice() {
      const date = formatDate(this.previewData.collectionDate)
      if (!(await confirmAction(t('verein', 'Advance notice'), n('verein', 'Send an advance notice of the collection on {date} to %n member by email?', 'Send an advance notice of the collection on {date} to %n members by email?', this.membersWithEmail, { date }), { labelConfirm: t('verein', 'Send'), severity: 'warning' }))) return
      this.noticeBusy = true
      // everyone is told the previewed date, also if sending runs past midnight
      const params = { ...this.requestParams(), collectionDate: this.previewData.collectionDate }
      const earlier = this.noticeResult?.sent || []
      const { results, rest, unsure, error } = await sendInBatches(this.toNotify, async (part) =>
        (await axios.post(generateUrl('/apps/verein/sepa/notice'), { ...params, memberIds: part.map(m => m.memberId).join(',') })).data)
      this.noticeBusy = false
      const sent = results.flatMap(r => r.sent)
      const failed = results.flatMap(r => r.failed)
      this.noticeResult = { sent: [...earlier, ...sent], withoutEmail: results.flatMap(r => r.withoutEmail), failed: [...failed, ...rest], collectionDate: params.collectionDate }
      // the file must be collected on the announced date, also after a reload of the preview
      this.collectionDate = params.collectionDate
      if (sent.length) showSuccess(n('verein', '%n advance notice sent', '%n advance notices sent', sent.length))
      if (failed.length) showError(n('verein', '%n email could not be sent. The Nextcloud administrator can check the mail server settings and the log.', '%n emails could not be sent. The Nextcloud administrator can check the mail server settings and the log.', failed.length))
      if (error) {
        let message = t('verein', 'Sending stopped ({reason}). Sending again only reaches members without a confirmed advance notice.', { reason: extractErrorMessage(error, '') })
        if (unsure) message += ' ' + n('verein', 'For %n of them it is unclear whether the email was sent.', 'For %n of them it is unclear whether the emails were sent.', unsure)
        showError(message)
      }
    },
    async preview() {
      try {
        const response = await axios.post(
          generateUrl('/apps/verein/sepa/preview'),
          this.requestParams()
        )
        this.previewData = response.data
        this.noticeResult = null
      } catch (error) {
        console.error('Error loading preview:', error)
        this.previewData = null
        showError(extractErrorMessage(error, t('verein', 'Error loading the preview')))
      }
    },
    async loadCollections() {
      try {
        const res = await api.get('sepa/collections')
        this.collections = res.data.collections || []
      } catch (error) {
        this.collections = []
      }
    },
    async closeCollection(collection, paid) {
      const question = paid
        ? n('verein', 'Mark %n fee of this collection as paid? Only do this once the money has arrived.', 'Mark %n fees of this collection as paid? Only do this once the money has arrived.', collection.stillCollecting)
        : n('verein', 'Set %n fee of this collection to unpaid again? Do this only if the file was not submitted or the bank rejected it – the next SEPA file will contain it again.', 'Set %n fees of this collection to unpaid again? Do this only if the file was not submitted or the bank rejected it – the next SEPA file will contain them again.', collection.stillCollecting)
      const label = paid ? t('verein', 'Mark as paid') : t('verein', 'Set to unpaid again')
      if (!(await confirmAction(label, question, { labelConfirm: label, severity: 'warning' }))) return
      this.marking = true
      try {
        await api.post(`sepa/collections/${collection.id}/close`, { paid: paid ? 1 : 0 })
        showSuccess(paid ? t('verein', 'Fees marked as paid') : t('verein', 'Fees set to unpaid again'))
        this.previewData = null
        await this.loadCollections()
      } catch (error) {
        showError(extractErrorMessage(error, t('verein', 'The change failed')))
      } finally {
        this.marking = false
      }
    },
    rememberFormat() {
      try {
        window.localStorage.setItem('verein.sepaFormat', this.format)
      } catch (e) {
        // no storage: the choice just is not remembered
      }
    },
    async generateSepa() {
      try {
        const response = await axios.post(
          generateUrl('/apps/verein/sepa/export'),
          { ...this.requestParams(), format: this.format },
          { responseType: 'blob' }
        )

        // Download file
        const blob = new Blob([response.data], { type: 'application/xml' })
        const url = window.URL.createObjectURL(blob)
        const a = document.createElement('a')
        a.href = url
        a.download = `sepa_export_${new Date().toISOString().split('T')[0]}.xml`
        a.click()
        window.URL.revokeObjectURL(url)
        showSuccess(t('verein', 'SEPA XML downloaded'))
        // the fees are now "in collection" (see the list of collections)
        this.previewData = null
        await this.loadCollections()
        const skipped = parseInt(response.headers['x-sepa-skipped'] || '0', 10)
        if (skipped > 0) {
          showError(n('verein', 'Attention: %n unpaid fee is not in the export (for example no IBAN or no mandate). See the preview for details.', 'Attention: %n unpaid fees are not in the export (for example no IBAN or no mandate). See the preview for details.', skipped))
        }
      } catch (error) {
        console.error('Error generating SEPA:', error)
        showError(await this.blobErrorMessage(error, t('verein', 'Error creating the SEPA file')))
      }
    }
  }
}
</script>

<style scoped>
.sepa-export {
  padding: 20px;
}

.form-container,
.preview-container {
  background: var(--color-background-hover);
  padding: 20px;
  margin: 20px 0;
  border-radius: 8px;
}

.form-group {
  margin-bottom: 15px;
  max-width: 480px;
}

.creditor-info p {
  margin: 4px 0;
}

.missing {
  color: var(--color-error);
}

.form-buttons {
  margin-top: 15px;
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.preview-summary {
  background: var(--color-main-background);
  padding: 15px;
  border-radius: 4px;
  margin-bottom: 20px;
}

.date-field { display: flex; flex-direction: column; gap: 4px; max-width: 480px; margin-bottom: 15px; }
.date-field input { max-width: 200px; }
.hint { color: var(--color-text-maxcontrast); }
.warning-text { color: var(--color-error-text, var(--color-error)); }
.notice-box { background: var(--color-main-background); border-radius: 4px; padding: 15px; margin-bottom: 20px; }
.notice-box h4 { margin-top: 0; }
.notice-result p { margin: 8px 0 0; }

.booking-total td { font-weight: bold; }
.bookkeeping-hint { margin: 12px 0 0; }
.bookkeeping-hint a { text-decoration: underline; }

.mark-paid { display: flex; gap: 12px; align-items: center; flex-wrap: wrap; margin-bottom: 20px; }
.mark-paid p { margin: 0; flex: 1 1 320px; }

.skipped-warning {
  background: var(--color-warning-hover, #fff3cd);
  color: var(--color-main-text);
  border-left: 4px solid var(--color-warning, #e9a800);
  padding: 10px 15px;
  border-radius: 4px;
  margin-bottom: 20px;
}

.preview-summary p {
  margin: 5px 0;
}

table {
  width: 100%;
  border-collapse: collapse;
  margin-top: 10px;
  background: var(--color-main-background);
}

th,
td {
  padding: 12px;
  text-align: left;
  border-bottom: 1px solid var(--color-border);
}

th {
  background-color: var(--color-background-hover);
  font-weight: bold;
}
</style>
