<!--
  - SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
  <div class="clubs-page">
    <h2>{{ t('verein', 'Club: {name}', { name: club ? club.name : '–' }) }}</h2>

    <!-- Club data -->
    <div v-if="club && canManage" class="card">
      <h3>{{ t('verein', 'Club data') }}</h3>
      <form class="grid" @submit.prevent="saveClub">
        <NcTextField :model-value="form.name" @update:model-value="form.name = $event" :label="t('verein', 'Name of the club')" required />
        <NcTextField :model-value="form.street" @update:model-value="form.street = $event" :label="t('verein', 'Street')" />
        <NcTextField :model-value="form.postalCode" @update:model-value="form.postalCode = $event" :label="t('verein', 'Postal code')" />
        <NcTextField :model-value="form.city" @update:model-value="form.city = $event" :label="t('verein', 'City')" />
        <NcTextField
          class="wide"
          :model-value="form.documentsPath"
          @update:model-value="form.documentsPath = $event"
          :label="t('verein', 'Team folder in Files')"
          :placeholder="t('verein', '/My club')"
          :helper-text="t('verein', 'Path of the club\'s folder, where documents and the signed SEPA mandates are stored.')"
        />
        <NcTextField
          class="wide"
          :model-value="form.calendarGroups"
          @update:model-value="form.calendarGroups = $event"
          :label="t('verein', 'Nextcloud groups for the club calendar')"
          :placeholder="t('verein', 'board, members')"
          :helper-text="t('verein', 'Comma-separated. Members of these Nextcloud groups automatically see the calendar “Club events” with birthdays and membership anniversaries in their Calendar app and on their phones (read-only). Birthdays are personal data – only enter groups that should see them.')"
        />
        <h4 class="wide">{{ t('verein', 'Member address book') }}</h4>
        <NcTextField
          class="wide"
          :model-value="form.addressBookGroups"
          @update:model-value="form.addressBookGroups = $event"
          :label="t('verein', 'Nextcloud groups for the member address book')"
          :placeholder="t('verein', 'board, coaches')"
          :helper-text="t('verein', 'Comma-separated. Members of these Nextcloud groups see the address book “Members” with the active members’ name, email and phone in the Contacts app, in Thunderbird and on their phones (read-only, always up to date). Position, office and groups appear as categories. Empty = nobody. Contact data is personal data – only enter groups that need it.')"
        />
        <div class="wide address-book-fields">
          <span>{{ t('verein', 'Also show in the address book:') }}</span>
          <NcCheckboxRadioSwitch type="checkbox" :model-value="form.addressBookAddress" @update:model-value="form.addressBookAddress = $event">
            {{ t('verein', 'Address') }}
          </NcCheckboxRadioSwitch>
          <NcCheckboxRadioSwitch type="checkbox" :model-value="form.addressBookBirthDate" @update:model-value="form.addressBookBirthDate = $event">
            {{ t('verein', 'Date of birth') }}
          </NcCheckboxRadioSwitch>
          <NcCheckboxRadioSwitch type="checkbox" :model-value="form.addressBookPhoto" @update:model-value="form.addressBookPhoto = $event">
            {{ t('verein', 'Photos (only those released for the address book in the member form)') }}
          </NcCheckboxRadioSwitch>
        </div>
        <NcCheckboxRadioSwitch class="wide" type="checkbox" :model-value="form.donationsEnabled" @update:model-value="form.donationsEnabled = $event">
          {{ t('verein', 'Members can donate online under “My data” (needs a Mollie API key)') }}
        </NcCheckboxRadioSwitch>
        <h4 class="wide">{{ t('verein', 'Emails from the club') }}</h4>
        <p class="wide hint">
          {{ t('verein', 'Reminder letters can be sent by email. They go out through the mail server the Nextcloud administrator has set up (Administration settings → Basic settings → Email server), from its sender address; here you set the name recipients see and the address their replies go to.') }}
        </p>
        <NcTextField
          :model-value="form.mailSenderName"
          @update:model-value="form.mailSenderName = $event"
          :label="t('verein', 'Sender name')"
          :placeholder="form.name"
        />
        <NcTextField
          :model-value="form.mailReplyTo"
          @update:model-value="form.mailReplyTo = $event"
          type="email"
          :label="t('verein', 'Reply-to address')"
          :placeholder="t('verein', 'e.g. board@example.org')"
        />
        <NcTextField
          class="wide"
          :model-value="form.mailLogoUrl"
          @update:model-value="form.mailLogoUrl = $event"
          type="url"
          maxlength="500"
          :label="t('verein', 'Address of the logo (optional)')"
          :placeholder="t('verein', 'e.g. https://example.org/logo.png')"
          :helper-text="t('verein', 'Shown at the end of the club’s emails. The image must be publicly reachable, e.g. on the club’s website. Many mail programs only show it after a confirmation.')"
        />
        <h4 class="wide">{{ t('verein', 'Offices') }}</h4>
        <label class="wide welcome-body">
          <span>{{ t('verein', 'Offices in the club (one per line), e.g. 1st chair, secretary, youth leader') }}</span>
          <textarea v-model="form.offices" rows="4" />
        </label>
        <p class="wide hint">{{ t('verein', 'An office is chosen in the member form and shown in the member list. It is a title only: the permissions still come from the position (member, treasurer, board).') }}</p>
        <h4 class="wide">{{ t('verein', 'Membership confirmation by email') }}</h4>
        <p class="wide hint">{{ t('verein', 'Sent only on request: when adding a member or from the member’s actions, never when importing. The member’s IBAN appears shortened only. The same text is attached as a PDF letter with the logo and can be downloaded from the member’s actions.') }}</p>
        <NcTextField
          class="wide"
          :model-value="form.welcomeSubject"
          @update:model-value="form.welcomeSubject = $event"
          :label="t('verein', 'Subject')"
          maxlength="200"
        />
        <label class="wide welcome-body">
          <span>{{ t('verein', 'Text') }}</span>
          <textarea v-model="form.welcomeBody" rows="8" maxlength="10000" />
        </label>
        <details class="wide">
          <summary>{{ t('verein', 'Available placeholders') }}</summary>
          <p class="hint"><code>{vorname} {nachname} {name} {anrede} {strasse} {plz} {ort} {email} {telefon} {geburtsdatum} {eintritt} {mitgliedsnummer} {beitragskategorie} {iban} {mandatsreferenz} {verein} {vereinsstrasse} {vereinsplz} {vereinsort} {vereinsiban} {vereinsbic} {glaeubigerid} {amt}</code></p>
          <p class="hint">{{ t('verein', 'Own fields: {example}, with the name of the field. Only fields the sender may see are filled in.', { example: '{feld:Trainerlizenz}' }) }}</p>
        </details>
        <div class="actions">
          <NcButton type="submit" variant="primary" :disabled="busy">{{ t('verein', 'Save') }}</NcButton>
        </div>
      </form>
    </div>
    <p v-else-if="club" class="hint">{{ t('verein', 'You are not allowed to change the club data.') }}</p>

    <!-- Bank accounts -->
    <div v-if="club && canManage" class="card">
      <h3>{{ t('verein', 'Bank accounts') }}</h3>
      <p class="hint">
        {{ t('verein', 'A club can have several bank accounts. The label, BIC and creditor ID are used for the SEPA export.') }}
      </p>
      <div v-if="club.accounts.length" class="table-scroll">
        <table class="accounts">
          <thead>
            <tr><th>{{ t('verein', 'Label') }}</th><th>IBAN</th><th>BIC</th><th>{{ t('verein', 'Creditor ID') }}</th><th>{{ t('verein', 'Actions') }}</th></tr>
          </thead>
          <tbody>
            <tr v-for="a in club.accounts" :key="a.id">
              <td>{{ a.label || '–' }} <span v-if="a.isDefault" class="badge">{{ t('verein', 'default') }}</span></td>
              <td>{{ a.iban }}</td>
              <td>{{ a.bic || '–' }}</td>
              <td>{{ a.creditorId || '–' }}</td>
              <td>
                <div class="row-actions">
                  <NcButton variant="secondary" @click="editAccount(a)">{{ t('verein', 'Edit') }}</NcButton>
                  <NcActions force-menu :aria-label="t('verein', 'More actions for {name}', { name: a.label || a.iban })">
                    <NcActionButton close-after-click @click="removeAccount(a)">{{ t('verein', 'Delete') }}</NcActionButton>
                  </NcActions>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <p v-else class="hint">{{ t('verein', 'No account yet.') }}</p>

      <h4>{{ accountForm.id ? t('verein', 'Edit bank account') : t('verein', 'Add bank account') }}</h4>
      <form class="grid" @submit.prevent="saveAccount">
        <NcTextField :model-value="accountForm.label" @update:model-value="accountForm.label = $event" :label="t('verein', 'Label')" :placeholder="t('verein', 'e.g. club account')" />
        <NcTextField :model-value="accountForm.iban" @update:model-value="accountForm.iban = $event" label="IBAN" required />
        <NcTextField :model-value="accountForm.bic" @update:model-value="accountForm.bic = $event" label="BIC" />
        <NcTextField :model-value="accountForm.creditorId" @update:model-value="accountForm.creditorId = $event" :label="t('verein', 'Creditor identifier (SEPA)')" placeholder="DE98ZZZ09999999999" />
        <label class="checkbox-field">
          <input v-model="accountForm.isDefault" type="checkbox" />
          <span>{{ t('verein', 'Default account') }}</span>
        </label>
        <div class="actions">
          <NcButton type="submit" variant="primary" :disabled="busy">{{ accountForm.id ? t('verein', 'Save') : t('verein', 'Add') }}</NcButton>
          <NcButton v-if="accountForm.id" type="button" variant="tertiary" @click="resetAccountForm">{{ t('verein', 'Cancel') }}</NcButton>
        </div>
      </form>
    </div>

    <MollieKey v-if="club && canManage" :key="`mollie-${club.id}`" :club-id="club.id" />

    <!-- Fee categories -->
    <div v-if="club && canManage" class="card">
      <h3>{{ t('verein', 'Fee categories') }}</h3>
      <p class="hint">
        {{ t('verein', 'Each fee category has an amount and a payment interval; the amount applies to each payment (e.g. 5 € monthly or 60 € yearly). The default category applies to members without a category of their own (member form). An amount of 0 means fee-exempt (e.g. honorary members). The categories are used by the annual fee run (“Finances” tab).') }}
      </p>
      <div v-if="club.feeRates && club.feeRates.length" class="table-scroll">
        <table class="accounts">
          <thead><tr><th>{{ t('verein', 'Fee category') }}</th><th>{{ t('verein', 'Fee') }}</th><th>{{ t('verein', 'Payment interval') }}</th><th>{{ t('verein', 'Actions') }}</th></tr></thead>
          <tbody>
            <tr v-for="r in club.feeRates" :key="r.id">
              <td>
                {{ r.name }} <span v-if="r.isDefault" class="badge">{{ t('verein', 'default') }}</span>
                <div v-if="r.joinFee" class="hint">{{ t('verein', 'Admission fee: {amount}', { amount: formatMoney(r.joinFee) }) }}</div>
              </td>
              <td v-if="hasAgeTiers(r)">
                {{ ageTierSummary(r) }}
                <div class="hint">{{ t('verein', 'Age on {date} of the fee year', { date: ageCutoffLabel(r) }) }}</div>
              </td>
              <td v-else>{{ formatMoney(r.amount) }}</td>
              <td>{{ intervalLabel(r.billingInterval) }}</td>
              <td>
                <div class="row-actions">
                  <NcButton variant="secondary" @click="editRate(r)">{{ t('verein', 'Edit') }}</NcButton>
                  <NcActions force-menu :aria-label="t('verein', 'More actions for {name}', { name: r.name })">
                    <NcActionButton close-after-click @click="removeRate(r)">{{ t('verein', 'Delete') }}</NcActionButton>
                  </NcActions>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <p v-else class="hint">{{ t('verein', 'No category yet.') }}</p>

      <h4>{{ rateForm.id ? t('verein', 'Edit fee category') : t('verein', 'Add fee category') }}</h4>
      <form class="grid" @submit.prevent="saveRate">
        <NcTextField :model-value="rateForm.name" @update:model-value="rateForm.name = $event" :label="t('verein', 'Name')" :placeholder="t('verein', 'e.g. adults')" required />
        <NcTextField v-if="!rateForm.byAge" :model-value="rateForm.amount" @update:model-value="rateForm.amount = $event" type="number" min="0" step="0.01" :label="t('verein', 'Amount per payment in €')" placeholder="24" required />
        <NcSelect v-model="rateForm.billingInterval" :options="intervalChoices" :reduce="option => option.id" label="label" :input-label="t('verein', 'Payment interval')" :clearable="false" />
        <NcTextField :model-value="rateForm.joinFee" @update:model-value="rateForm.joinFee = $event" type="number" min="0" step="0.01" :label="t('verein', 'One-time admission fee in € (optional)')" :helper-text="t('verein', 'Charged once, in the fee run of the year a member joins.')" />
        <NcTextField :model-value="rateForm.feeText" @update:model-value="rateForm.feeText = $event" maxlength="140" :label="t('verein', 'Own payment text (optional)')" :helper-text="t('verein', 'Replaces “Membership fee …” on the fee and the direct debit. {period} is replaced by the billing period.')" />
        <label class="checkbox-field">
          <input v-model="rateForm.byAge" type="checkbox" />
          <span>{{ t('verein', 'Fee depends on age') }}</span>
        </label>
        <div v-if="rateForm.byAge" class="age-tiers">
          <div v-for="(tier, index) in rateForm.tiers" :key="index" class="age-tier">
            <NcTextField :model-value="String(tier.fromAge)" @update:model-value="tier.fromAge = $event" type="number" min="0" max="150" step="1" :label="t('verein', 'From age')" :disabled="index === 0" required />
            <NcTextField :model-value="tier.amount" @update:model-value="tier.amount = $event" type="number" min="0" step="0.01" :label="t('verein', 'Amount per payment in €')" required />
            <NcButton type="button" variant="tertiary" :disabled="index === 0" @click="rateForm.tiers.splice(index, 1)">{{ t('verein', 'Remove') }}</NcButton>
          </div>
          <div>
            <NcButton type="button" variant="secondary" @click="rateForm.tiers.push({ fromAge: '', amount: '' })">{{ t('verein', 'Add age tier') }}</NcButton>
          </div>
          <div class="age-tier">
            <NcTextField :model-value="rateForm.cutoffDay" @update:model-value="rateForm.cutoffDay = $event" type="number" min="1" max="31" step="1" :label="t('verein', 'Cut-off day')" required />
            <NcTextField :model-value="rateForm.cutoffMonth" @update:model-value="rateForm.cutoffMonth = $event" type="number" min="1" max="12" step="1" :label="t('verein', 'Cut-off month')" required />
          </div>
          <p class="hint">{{ t('verein', 'The age a member has reached on this day of the fee year sets the fee. The annual fee run reports members without a date of birth instead of charging them.') }}</p>
        </div>
        <label class="checkbox-field">
          <input v-model="rateForm.isDefault" type="checkbox" />
          <span>{{ t('verein', 'Default category') }}</span>
        </label>
        <div class="actions">
          <NcButton type="submit" variant="primary" :disabled="busy">{{ rateForm.id ? t('verein', 'Save') : t('verein', 'Add') }}</NcButton>
          <NcButton v-if="rateForm.id" type="button" variant="tertiary" @click="resetRateForm">{{ t('verein', 'Cancel') }}</NcButton>
        </div>
      </form>
    </div>

    <!-- Automatic rights -->
    <CustomFields v-if="club && canManage" :key="club.id" />

    <div v-if="club && canManageRoles" class="card">
      <h3>{{ t('verein', 'Automatic permissions') }}</h3>
      <p class="hint">
        {{ t('verein', 'Members with a linked Nextcloud account (member form) automatically get a role in this club according to their position. These permissions end automatically when someone leaves or dies. Empty = no automatic permissions. Roles assigned in the “Roles” tab are kept.') }}
      </p>
      <form class="grid" @submit.prevent="saveMapping">
        <NcSelect
          v-for="m in mappingRows"
          :key="m.key"
          v-model="mapping[m.key]"
          :options="roleOptions"
          :reduce="r => r.id"
          label="name"
          :input-label="m.label"
          :placeholder="t('verein', 'no automatic role')"
        />
        <div class="actions">
          <NcButton type="submit" variant="primary" :disabled="busy">{{ t('verein', 'Save') }}</NcButton>
        </div>
      </form>
    </div>

    <div v-if="club && (isAdmin || (canManage && club.accountGroup))" class="card">
      <h3>{{ t('verein', 'Nextcloud accounts for new members') }}</h3>
      <p class="hint">
        {{ t('verein', 'Members added one by one automatically get a Nextcloud account in this group and an email to set their password. Importing members creates no accounts. Empty = no accounts.') }}
      </p>
      <form v-if="isAdmin" class="grid" @submit.prevent="saveAccountGroup">
        <NcTextField :model-value="accountGroup" @update:model-value="accountGroup = $event" :label="t('verein', 'Nextcloud group for new accounts')" :placeholder="t('verein', 'e.g. members')" maxlength="64" />
        <div class="actions">
          <NcButton type="submit" variant="primary" :disabled="busy">{{ t('verein', 'Save') }}</NcButton>
        </div>
      </form>
      <p v-else>{{ t('verein', 'Group: {name}. Only a Nextcloud administrator can change this.', { name: club.accountGroup }) }}</p>
    </div>

    <Backups v-if="backupAccess" />

    <!-- Nextcloud administrators: add / remove clubs -->
    <div v-if="isAdmin" class="card">
      <h3>{{ t('verein', 'Manage clubs (administrator)') }}</h3>
      <form class="grid" @submit.prevent="createClub">
        <NcTextField :model-value="newClubName" @update:model-value="newClubName = $event" :label="t('verein', 'Name of the new club')" required />
        <div class="actions">
          <NcButton type="submit" variant="primary" :disabled="busy">{{ t('verein', 'Create club') }}</NcButton>
        </div>
      </form>
      <p v-if="club" class="delete-row">
        <NcButton variant="error" :disabled="busy" @click="deleteClub">{{ t('verein', 'Delete “{name}”', { name: club.name }) }}</NcButton>
        <span class="hint">{{ t('verein', 'Only possible when the club has no members left.') }}</span>
      </p>
    </div>
  </div>
</template>

<script>
import { reactive, ref, computed, watch, onMounted } from 'vue'
import { showSuccess, showError } from '@nextcloud/dialogs'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import Backups from './Backups.vue'
import CustomFields from './CustomFields.vue'
import MollieKey from './MollieKey.vue'
import { api } from '../api'
import { confirmAction } from '../confirm'
import { extractErrorMessage } from '../errorMessage'
import { t } from '@nextcloud/l10n'
import { formatMoney } from '../format'
import { hasAgeTiers, ageTierSummary, ageCutoffLabel, intervalOptions, intervalLabel } from '../feeRates'
import { clubState, currentClub, loadClubs, setCurrentClub, can } from '../store/club'

const emptyAccount = () => ({ id: null, label: '', iban: '', bic: '', creditorId: '', isDefault: false })

export default {
  name: 'Clubs',
  components: { NcActionButton, NcActions, NcButton, NcTextField, NcSelect, NcCheckboxRadioSwitch, Backups, CustomFields, MollieKey },
  setup() {
    const busy = ref(false)
    const newClubName = ref('')
    const accountGroup = ref('')
    const accountForm = reactive(emptyAccount())
    const form = reactive({ name: '', street: '', postalCode: '', city: '', documentsPath: '', calendarGroups: '', addressBookGroups: '', addressBookAddress: false, addressBookBirthDate: false, addressBookPhoto: false, donationsEnabled: false, mailSenderName: '', mailReplyTo: '', mailLogoUrl: '', welcomeSubject: '', welcomeBody: '', offices: '' })

    const club = computed(() => currentClub.value)
    const isAdmin = computed(() => clubState.isAdmin)
    const backupAccess = computed(() => clubState.backupAccess)
    const canManage = computed(() => can('verein.club.manage'))
    const canManageRoles = computed(() => can('verein.role.manage'))

    // automatic rights: membership role -> app role
    const roleOptions = ref([])
    const mapping = reactive({ member: null, treasurer: null, admin: null })
    const mappingRows = [
      { key: 'admin', label: t('verein', 'Role for the board') },
      { key: 'treasurer', label: t('verein', 'Role for the treasurer') },
      { key: 'member', label: t('verein', 'Role for members') }
    ]
    const fillMapping = () => {
      const m = club.value?.roleMapping || {}
      mapping.member = m.member ?? null
      mapping.treasurer = m.treasurer ?? null
      mapping.admin = m.admin ?? null
    }
    onMounted(async () => {
      if (!canManageRoles.value) return
      try {
        const res = await api.get('roles')
        roleOptions.value = Array.isArray(res.data) ? res.data : []
      } catch (e) {
        roleOptions.value = []
      }
    })

    const fillForm = () => {
      const c = club.value
      Object.assign(form, {
        name: c?.name || '',
        street: c?.street || '',
        postalCode: c?.postalCode || '',
        city: c?.city || '',
        documentsPath: c?.documentsPath || '',
        donationsEnabled: !!c?.donationsEnabled,
        mailSenderName: c?.mailSenderName || '',
        mailReplyTo: c?.mailReplyTo || '',
        mailLogoUrl: c?.mailLogoUrl || '',
        welcomeSubject: c?.welcomeSubject || '',
        welcomeBody: c?.welcomeBody || '',
        offices: (c?.offices || []).join('\n'),
        calendarGroups: (c?.calendarGroups || []).join(', '),
        addressBookGroups: (c?.addressBookGroups || []).join(', '),
        addressBookAddress: (c?.addressBookFields || []).includes('address'),
        addressBookBirthDate: (c?.addressBookFields || []).includes('birthDate'),
        addressBookPhoto: (c?.addressBookFields || []).includes('photo')
      })
    }
    watch(club, () => { fillForm(); fillMapping(); accountGroup.value = club.value?.accountGroup || '' }, { immediate: true })

    const run = async (action, okMessage) => {
      busy.value = true
      try {
        await action()
        if (okMessage) showSuccess(okMessage)
        return true
      } catch (error) {
        showError(extractErrorMessage(error, t('verein', 'Action failed')))
        return false
      } finally {
        busy.value = false
      }
    }

    const saveClub = () => run(async () => {
      const { addressBookAddress, addressBookBirthDate, addressBookPhoto, ...data } = form
      data.addressBookFields = [addressBookAddress && 'address', addressBookBirthDate && 'birthDate', addressBookPhoto && 'photo'].filter(Boolean).join(',')
      await api.updateClub(club.value.id, data)
      await loadClubs()
    }, t('verein', 'Club data saved'))

    const saveMapping = () => run(async () => {
      await api.put(`clubs/${club.value.id}/role-mapping`, {
        member: mapping.member ?? '',
        treasurer: mapping.treasurer ?? '',
        admin: mapping.admin ?? ''
      })
      await loadClubs()
    }, t('verein', 'Automatic permissions saved'))

    const saveAccountGroup = () => run(async () => {
      await api.put(`clubs/${club.value.id}/account-group`, { group: accountGroup.value })
      await loadClubs()
    }, t('verein', 'Group for new accounts saved'))

    const createClub = async () => {
      let createdId = null
      const ok = await run(async () => {
        const res = await api.createClub({ name: newClubName.value })
        createdId = res.data?.data?.id
        await loadClubs()
      }, t('verein', 'Club created'))
      if (ok) {
        newClubName.value = ''
        if (createdId) setCurrentClub(createdId)
      }
    }

    const deleteClub = async () => {
      if (!(await confirmAction(t('verein', 'Delete club'), t('verein', 'Delete club “{name}”? Its bank accounts, role assignments and the fees of former members will be lost.', { name: club.value.name }), { labelConfirm: t('verein', 'Delete'), severity: 'error' }))) return
      const ok = await run(async () => {
        await api.deleteClub(club.value.id)
        clubState.currentId = null
        await loadClubs()
      }, t('verein', 'Club deleted'))
      if (!ok) await loadClubs()
    }

    // fee categories
    const emptyRate = () => ({ id: null, name: '', amount: '', isDefault: false, billingInterval: 'yearly', joinFee: '', feeText: '', byAge: false, tiers: [{ fromAge: 0, amount: '' }], cutoffDay: '31', cutoffMonth: '12' })
    const rateForm = reactive(emptyRate())
    const resetRateForm = () => Object.assign(rateForm, emptyRate())
    const editRate = (r) => {
      const [month, day] = (r.ageCutoff || '12-31').split('-')
      Object.assign(rateForm, {
        ...emptyRate(),
        id: r.id,
        name: r.name,
        amount: hasAgeTiers(r) ? '' : String(r.amount),
        isDefault: r.isDefault,
        billingInterval: r.billingInterval,
        joinFee: r.joinFee ? String(r.joinFee) : '',
        feeText: r.feeText || '',
        byAge: hasAgeTiers(r),
        tiers: hasAgeTiers(r) ? r.ageTiers.map(tier => ({ fromAge: tier.fromAge, amount: String(tier.amount) })) : emptyRate().tiers,
        cutoffDay: String(Number(day)),
        cutoffMonth: String(Number(month)),
      })
    }
    const saveRate = async () => {
      const ok = await run(async () => {
        const payload = {
          name: rateForm.name,
          amount: rateForm.amount,
          isDefault: rateForm.isDefault,
          billingInterval: rateForm.billingInterval,
          joinFee: rateForm.joinFee,
          feeText: rateForm.feeText,
          // the API layer sends form fields, which cannot carry a list of objects
          ageTiers: rateForm.byAge ? JSON.stringify(rateForm.tiers) : '',
          ageCutoff: rateForm.byAge ? `${String(rateForm.cutoffMonth).padStart(2, '0')}-${String(rateForm.cutoffDay).padStart(2, '0')}` : null,
        }
        if (rateForm.id) {
          await api.put(`clubs/${club.value.id}/fee-rates/${rateForm.id}`, payload)
        } else {
          await api.post(`clubs/${club.value.id}/fee-rates`, payload)
        }
        await loadClubs()
      }, t('verein', 'Fee category saved'))
      if (ok) resetRateForm()
    }
    const removeRate = async (r) => {
      if (!(await confirmAction(t('verein', 'Delete fee category'), t('verein', 'Delete fee category “{name}”?', { name: r.name }), { labelConfirm: t('verein', 'Delete'), severity: 'error' }))) return
      await run(async () => {
        await api.delete(`clubs/${club.value.id}/fee-rates/${r.id}`)
        await loadClubs()
      }, t('verein', 'Fee category deleted'))
    }

    const resetAccountForm = () => Object.assign(accountForm, emptyAccount())
    // null (label, BIC, creditor ID not set) would make NcTextField render nothing, so empty fields stay ''
    const editAccount = (a) => Object.assign(accountForm, emptyAccount(), Object.fromEntries(Object.entries(a).filter(([, v]) => v !== null)))

    const saveAccount = async () => {
      const ok = await run(async () => {
        const payload = { ...accountForm }
        if (accountForm.id) {
          await api.updateClubAccount(club.value.id, accountForm.id, payload)
        } else {
          await api.createClubAccount(club.value.id, payload)
        }
        await loadClubs()
      }, t('verein', 'Bank account saved'))
      if (ok) resetAccountForm()
    }

    const removeAccount = async (a) => {
      if (!(await confirmAction(t('verein', 'Delete bank account'), t('verein', 'Delete bank account {iban}?', { iban: a.iban }), { labelConfirm: t('verein', 'Delete'), severity: 'error' }))) return
      await run(async () => {
        await api.deleteClubAccount(club.value.id, a.id)
        await loadClubs()
      }, t('verein', 'Bank account deleted'))
    }

    return {
      t,
      formatMoney, hasAgeTiers, ageTierSummary, ageCutoffLabel, intervalLabel, intervalChoices: intervalOptions(),
      rateForm, saveRate, editRate, removeRate, resetRateForm,
      busy, club, isAdmin, backupAccess, canManage, canManageRoles, roleOptions, mapping, mappingRows, saveMapping, form, accountForm, newClubName,
      accountGroup, saveAccountGroup, saveClub, createClub, deleteClub, saveAccount, editAccount, removeAccount, resetAccountForm
    }
  }
}
</script>

<style scoped>
.clubs-page { padding: 20px; display: flex; flex-direction: column; gap: 16px; }
.card {
  background: var(--color-main-background);
  border: 1px solid var(--color-border);
  border-radius: 12px;
  padding: 20px;
}
.card h3 { margin-top: 0; }
.grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
  gap: 12px;
  align-items: start;
}
/* NcSelect's own min-width (260px) is wider than a grid cell */
.grid :deep(.v-select.select) { min-width: 0; width: 100%; }
.actions { grid-column: 1 / -1; display: flex; gap: 8px; }
.welcome-body { display: flex; flex-direction: column; gap: 4px; }
.welcome-body textarea { width: 100%; }
.address-book-fields { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 16px; }
.age-tiers { grid-column: 1 / -1; display: flex; flex-direction: column; gap: 8px; }
.age-tier { display: flex; flex-wrap: wrap; gap: 8px; align-items: end; }
.age-tier > * { flex: 1 1 120px; }
.hint { color: var(--color-text-maxcontrast); }
.accounts { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
.accounts th, .accounts td { padding: 8px; text-align: left; border-bottom: 1px solid var(--color-border); }
.row-actions { display: flex; gap: 4px; align-items: center; }
/* fields with a long explanation get the full width instead of a narrow column */
.wide { grid-column: 1 / -1; }
.badge {
  background: var(--color-primary-element);
  color: var(--color-primary-element-text);
  border-radius: 8px;
  padding: 1px 8px;
  font-size: 12px;
  margin-left: 6px;
}
.checkbox-field { display: flex; gap: 8px; align-items: center; }
.delete-row { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; margin-top: 16px; }
</style>
