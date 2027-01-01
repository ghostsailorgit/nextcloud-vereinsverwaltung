<!--
  - SPDX-FileCopyrightText: 2025 Wacken2012 and the nextcloud-verein contributors <https://github.com/Wacken2012/nextcloud-verein>
  - SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
  - SPDX-License-Identifier: AGPL-3.0-only
-->
<template>
  <div class="members-container">
    <!-- Add/edit form: only open while adding or editing, so the list gets the full width -->
    <div v-if="canManage && showForm" ref="formSection" class="form-section">
      <h2>{{ editingId ? t('verein', 'Edit member') : t('verein', 'Add member') }}</h2>

      <!-- Add a person who is already a member of another club (no duplicate) -->
      <div v-if="!editingId && !scoped" class="lookup-box">
        <h3 class="form-subheader">{{ t('verein', 'Add a person from another club') }}</h3>
        <NcTextField
          :model-value="lookupQuery"
          @update:model-value="onLookupInput"
          type="text"
          :label="t('verein', 'Search name')"
          :placeholder="t('verein', 'Last name or first name')"
        />
        <label class="date-field">
          <span>{{ t('verein', 'Date joined (this club)') }}</span>
          <input v-model="lookupJoinDate" type="date" class="form-input" />
        </label>
        <ul v-if="lookupResults.length" class="lookup-results">
          <li v-for="r in lookupResults" :key="r.id">
            <span>{{ r.fullName }} <small>({{ r.birthDate ? formatDate(r.birthDate) : t('verein', 'no date of birth') }}, {{ r.city || t('verein', 'no city') }})</small></span>
            <NcButton variant="secondary" :disabled="loading" @click="attachExisting(r)">{{ t('verein', 'Add to this club') }}</NcButton>
          </li>
        </ul>
        <p v-else-if="lookupQuery.trim().length >= 2 && lookupDone" class="hint">
          {{ t('verein', 'No matching person found in your other clubs.') }}
        </p>
      </div>

      <form @submit.prevent="saveMember" class="member-form">
        <h3 class="form-subheader">{{ t('verein', 'Personal data') }}</h3>
        <NcSelect
          v-model="formData.salutation"
          :options="salutationOptions"
          :reduce="option => option.id"
          label="label"
          :input-label="t('verein', 'Title')"
          :placeholder="t('verein', 'Select…')"
        />
        <NcTextField
          :model-value="formData.firstName"
          @update:model-value="formData.firstName = $event"
          type="text"
          :label="t('verein', 'First name')"
          placeholder="Max"
        />
        <NcTextField
          :model-value="formData.name"
          @update:model-value="formData.name = $event"
          type="text"
          :label="t('verein', 'Last name')"
          placeholder="Mustermann"
          required
        />
        <label class="date-field">
          <span>{{ t('verein', 'Date of birth') }}</span>
          <input v-model="formData.birthDate" type="date" class="form-input" />
        </label>

        <NcSelect
          v-model="formData.gender"
          :options="genderOptions"
          :reduce="option => option.id"
          label="label"
          :input-label="t('verein', 'Gender')"
          :placeholder="t('verein', 'Select…')"
        />

        <!-- #69: changed right away, not with "Save"; a new member gets a photo after saving -->
        <div v-if="editingId" class="photo-field">
          <img v-if="formData.photo" :src="photoUrl(formData, false)" class="photo-preview" :alt="t('verein', 'Photo')">
          <div class="photo-controls">
            <div class="photo-buttons">
              <NcButton variant="secondary" :disabled="photoBusy" @click="photoInput?.click()">
                {{ formData.photo ? t('verein', 'Replace photo') : t('verein', 'Upload photo') }}
              </NcButton>
              <NcButton v-if="formData.photo" variant="tertiary" :disabled="photoBusy" @click="removePhoto">
                {{ t('verein', 'Remove photo') }}
              </NcButton>
              <input ref="photoInput" type="file" accept="image/jpeg,image/png" class="hidden-visually" @change="uploadPhoto">
            </div>
            <NcCheckboxRadioSwitch
              type="checkbox"
              :model-value="!!formData.photoInAddressBook"
              :disabled="!formData.photo || photoBusy"
              @update:model-value="setPhotoInAddressBook"
            >
              {{ t('verein', 'Show the photo in the address book') }}
            </NcCheckboxRadioSwitch>
            <small class="hint">{{ t('verein', 'JPEG or PNG up to 5 MB, stored reduced to 512 pixels without location or camera data. Photo changes are saved right away.') }}</small>
            <small v-if="formData.photoInAddressBook && !clubShowsPhotos" class="hint">{{ t('verein', 'The address book shows photos only once the club switches them on in the club settings.') }}</small>
          </div>
        </div>

        <h3 class="form-subheader">{{ t('verein', 'Address') }}</h3>
        <NcTextField
          :model-value="formData.street"
          @update:model-value="formData.street = $event"
          type="text"
          :label="t('verein', 'Street')"
        />
        <NcTextField
          :model-value="formData.postalCode"
          @update:model-value="formData.postalCode = $event"
          type="text"
          :label="t('verein', 'Postal code')"
        />
        <NcTextField
          :model-value="formData.city"
          @update:model-value="formData.city = $event"
          type="text"
          :label="t('verein', 'City')"
        />
        <NcTextField
          :model-value="formData.email"
          @update:model-value="formData.email = $event"
          type="email"
          :label="t('verein', 'Email')"
          :disabled="isLocked('email')"
          :placeholder="t('verein', 'max@example.com (optional)')"
        />
        <NcTextField
          :model-value="formData.phone"
          @update:model-value="formData.phone = $event"
          type="tel"
          :label="t('verein', 'Phone')"
          maxlength="50"
        />

        <small v-if="!editingId && currentClub?.accountGroup" class="hint">{{ t('verein', 'With an email address, the member gets a Nextcloud account and an email to set a password.') }}</small>
        <label v-if="!editingId && canSendWelcome && formData.email" class="welcome-check">
          <input v-model="sendWelcomeOnCreate" type="checkbox" />
          <span>{{ t('verein', 'Send membership confirmation by email') }}</span>
        </label>

        <div class="account-link">
          <NcSelectUsers
            v-model="selectedUser"
            :options="userOptions"
            :input-label="t('verein', 'Linked Nextcloud account')"
            :disabled="isLocked('userId')"
            :placeholder="t('verein', 'Enter a name or account name')"
            @search="onUserSearch"
            @update:model-value="onUserPicked"
          />
          <p class="hint">
            {{ t('verein', 'Optional. Links this member to their Nextcloud account (e.g. for board members). They can then see their data under “My data”; the position and the linked account determine the automatic permissions.') }}
            <strong v-if="!canManageRoles">{{ t('verein', 'Only people allowed to manage roles can change the position and the linked account.') }}</strong>
            <span v-if="!formData.userId && userOptions.length">{{ t('verein', 'Matching names are suggested in the list.') }}</span>
          </p>
        </div>

        <h3 class="form-subheader">{{ t('verein', 'Membership') }}</h3>
        <NcTextField
          :model-value="formData.memberNumber"
          @update:model-value="formData.memberNumber = $event"
          type="text"
          :label="t('verein', 'Member number')"
          :placeholder="t('verein', 'optional')"
          maxlength="20"
        />
        <NcSelect
          v-if="!editingId && allGroups.length"
          v-model="newMemberGroups"
          :options="allGroups"
          label="name"
          multiple
          :input-label="scoped ? t('verein', 'Groups') + ' *' : t('verein', 'Groups')"
          :placeholder="t('verein', 'Select…')"
        />
        <label class="date-field">
          <span>{{ t('verein', 'Date joined') }}</span>
          <input v-model="formData.joinDate" type="date" class="form-input" />
        </label>
        <label class="date-field">
          <span>{{ t('verein', 'Date left') }}</span>
          <input v-model="formData.leaveDate" type="date" class="form-input" :disabled="formData.leaveUnknown || isLocked('leaveDate')" />
        </label>
        <label class="checkbox-field">
          <input v-model="formData.leaveUnknown" type="checkbox" :disabled="!!formData.leaveDate || isLocked('leaveUnknown')" />
          <span>{{ t('verein', 'Left, date unknown') }}</span>
        </label>
        <NcSelect
          v-model="formData.role"
          :options="roleOptions"
          :reduce="option => option.id"
          label="label"
          :input-label="t('verein', 'Position')"
          :clearable="false"
          :disabled="isLocked('role')"
        />
        <NcSelect
          v-if="officeOptions.length"
          v-model="formData.office"
          :options="officeOptions"
          :input-label="t('verein', 'Office')"
          :placeholder="t('verein', 'none')"
        />
        <NcSelect
          v-model="formData.feeRateId"
          class="fee-rate-select"
          :options="feeRateOptions"
          :reduce="r => r.id"
          label="label"
          :input-label="t('verein', 'Fee category')"
          :placeholder="t('verein', 'Club default')"
          :disabled="isLocked('feeRateId')"
        />
        <NcSelect
          :model-value="formData.payerMemberId || null"
          :options="payerOptions"
          :reduce="p => p.id"
          label="label"
          :input-label="t('verein', 'Paid by')"
          :placeholder="t('verein', 'the member themselves')"
          :disabled="isLocked('payerMemberId')"
          @update:model-value="formData.payerMemberId = $event ?? ''"
        />
        <label class="checkbox-field">
          <input v-model="formData.foundingMember" type="checkbox" />
          <span>{{ t('verein', 'Founding member') }}</span>
        </label>
        <label class="checkbox-field">
          <input v-model="formData.feeExemptJoinYear" type="checkbox" :disabled="isLocked('feeExemptJoinYear')" />
          <span>{{ t('verein', 'Fee-exempt in the year joined') }}</span>
        </label>
        <label class="checkbox-field">
          <input v-model="formData.honoraryMember" type="checkbox" :disabled="isLocked('honoraryMember')" />
          <span>{{ t('verein', 'Honorary member') }}</span>
        </label>
        <label v-if="formData.honoraryMember" class="checkbox-field">
          <input v-model="formData.honoraryPaysFee" type="checkbox" :disabled="isLocked('honoraryPaysFee')" />
          <span>{{ t('verein', 'Pays the fee voluntarily') }}</span>
        </label>
        <label class="checkbox-field">
          <input v-model="formData.deceased" type="checkbox" :disabled="isLocked('deceased')" />
          <span>{{ t('verein', 'Deceased') }}</span>
        </label>

        <!-- the own fields, grouped by section; the server sends only what the user may see, read-only where they may not change it -->
        <template v-for="group in customGroups" :key="group.key">
          <h3 class="form-subheader">{{ group.name || t('verein', 'More details') }}</h3>
          <template v-for="f in group.fields" :key="f.id">
            <label v-if="f.type === 'date'" class="date-field">
              <span>{{ fieldLabel(f) }}</span>
              <input v-model="formData.custom[f.id]" type="date" class="form-input" :disabled="!f.editable" />
            </label>
            <NcSelect
              v-else-if="f.type === 'select'"
              v-model="formData.custom[f.id]"
              :options="f.options"
              :input-label="fieldLabel(f)"
              :placeholder="t('verein', 'Select…')"
              :disabled="!f.editable"
            />
            <NcSelect
              v-else-if="f.type === 'multiselect'"
              v-model="formData.custom[f.id]"
              :options="f.options"
              :input-label="fieldLabel(f)"
              :placeholder="t('verein', 'Select…')"
              :disabled="!f.editable"
              :close-on-select="false"
              multiple
            />
            <label v-else-if="f.type === 'checkbox'" class="checkbox-field">
              <input type="checkbox" :checked="formData.custom[f.id] === '1'" :disabled="!f.editable" @change="formData.custom[f.id] = $event.target.checked ? '1' : ''" />
              <span>{{ f.label }}</span>
            </label>
            <NcTextArea
              v-else-if="f.type === 'longtext'"
              class="long-text-field"
              :model-value="formData.custom[f.id] ?? ''"
              @update:model-value="formData.custom[f.id] = $event"
              :label="fieldLabel(f)"
              :maxlength="MAX_LONG_TEXT"
              :disabled="!f.editable"
              resize="vertical"
              rows="4"
            />
            <NcTextField
              v-else
              :model-value="formData.custom[f.id] ?? ''"
              @update:model-value="formData.custom[f.id] = $event"
              :type="f.type === 'number' ? 'number' : 'text'"
              :label="fieldLabel(f)"
              :maxlength="f.type === 'text' ? MAX_TEXT : undefined"
              :disabled="!f.editable"
            />
          </template>
        </template>

        <h3 class="form-subheader">{{ t('verein', 'Bank details') }}</h3>
        <NcTextField
          :model-value="formData.iban"
          @update:model-value="formData.iban = $event"
          type="text"
          label="IBAN"
          :disabled="isLocked('iban')"
        />
        <NcTextField
          :model-value="formData.bic"
          @update:model-value="formData.bic = $event"
          type="text"
          label="BIC"
          :disabled="isLocked('bic')"
        />
        <p v-if="sharedLocked" class="hint">{{ t('verein', 'This person also belongs to another club in which you may not manage members, so the bank details, email address and “Deceased” can only be changed by someone who may do that in every one of those clubs.') }}</p>

        <h3 class="form-subheader">{{ t('verein', 'SEPA direct debit mandate (for this club)') }}</h3>
        <NcTextField
          :model-value="formData.mandateReference"
          @update:model-value="formData.mandateReference = $event"
          type="text"
          :label="t('verein', 'Mandate reference')"
          :placeholder="t('verein', 'empty = automatic')"
          :disabled="isLocked('mandateReference')"
        />
        <label class="date-field">
          <span>{{ t('verein', 'Date of signature') }}</span>
          <input v-model="formData.mandateDate" type="date" class="form-input" :disabled="isLocked('mandateDate')" />
        </label>
        <label class="checkbox-field">
          <input v-model="formData.mandateOnPaper" type="checkbox" :disabled="isLocked('mandateOnPaper')" />
          <span>{{ t('verein', 'SEPA mandate on paper') }}</span>
        </label>
        <div class="mandate-file">
          <span>{{ t('verein', 'Signed mandate (PDF)') }}</span>
          <div class="mandate-file-row">
            <a v-if="formData.mandateFile" :href="mandateFileUrl(formData.mandateFile)" target="_blank" rel="noopener">{{ formData.mandateFile }}</a>
            <span v-else class="hint">{{ t('verein', 'no file linked') }}</span>
            <NcButton type="button" variant="secondary" :disabled="isLocked('mandateFile')" @click="pickMandateFile">{{ t('verein', 'Choose file') }}</NcButton>
            <NcButton v-if="formData.mandateFile" type="button" variant="tertiary" :disabled="isLocked('mandateFile')" @click="formData.mandateFile = ''">{{ t('verein', 'Remove') }}</NcButton>
          </div>
        </div>

        <!-- next to the button that was just clicked: the form is longer than the screen -->
        <NcNoteCard v-if="alertError" ref="alertCard" type="error" class="form-error">
          <p>{{ alertError }}</p>
          <ul v-if="alertErrors.length">
            <li v-for="(error, index) in alertErrors" :key="index">{{ error }}</li>
          </ul>
        </NcNoteCard>
        <div class="form-actions">
          <NcButton type="submit" variant="primary" :disabled="loading">
            {{ loading ? t('verein', 'Saving…') : (editingId ? t('verein', 'Save') : t('verein', 'Add')) }}
          </NcButton>
          <NcButton type="button" variant="tertiary" @click="cancelEdit">
            {{ t('verein', 'Cancel') }}
          </NcButton>
        </div>
      </form>
    </div>

    <!-- Members Table -->
    <MemberImport v-if="canManage && showImport" @done="fetchMembers" />

    <div class="table-section">
      <div class="section-header">
        <h2>{{ t('verein', 'Member list') }}</h2>
        <div class="export-buttons">
          <NcButton v-if="canManage" variant="primary" @click="startAdd">
            {{ t('verein', 'Add member') }}
          </NcButton>
          <NcButton v-if="canManage && !scoped" variant="secondary" @click="showImport = !showImport">
            {{ showImport ? t('verein', 'Close import') : t('verein', 'Import CSV') }}
          </NcButton>
          <NcButton v-if="canManage" variant="secondary" :pressed="selectMode" @click="toggleSelectMode">
            {{ selectMode ? t('verein', 'End selection') : t('verein', 'Select members') }}
          </NcButton>
          <ExportButtons resource="members" inline />
        </div>
      </div>

      <NcTextField
        :model-value="searchQuery"
        @update:model-value="searchQuery = $event"
        class="member-search"
        :label="t('verein', 'Search members')"
        :placeholder="t('verein', 'Name, email, phone, address or number')"
        :show-trailing-button="searchQuery !== ''"
        trailing-button-icon="close"
        :trailing-button-label="t('verein', 'Clear search')"
        @trailing-button-click="searchQuery = ''"
      />

      <NcSelect
        v-if="groupOptions.length"
        v-model="groupFilter"
        class="member-search"
        :options="groupOptions"
        :input-label="t('verein', 'Group')"
        :placeholder="t('verein', 'All groups')"
      />

      <!-- filter by one of the club's own fields; the server sends only the fields and values the user may see -->
      <div v-if="customFields.length" class="field-filter">
        <NcSelect
          v-model="fieldFilterId"
          class="member-search"
          :options="customFields"
          :reduce="f => f.id"
          label="label"
          :input-label="t('verein', 'Own field')"
          :placeholder="t('verein', 'Filter by an own field')"
        />
        <NcSelect
          v-if="fieldFilterField"
          v-model="fieldFilterCondition"
          class="member-search"
          :options="fieldFilterConditions"
          :reduce="o => o.id"
          label="label"
          :input-label="t('verein', 'Condition')"
          :placeholder="t('verein', 'Any value')"
        />
        <NcTextField
          v-if="fieldFilterField && fieldFilterCondition === 'contains'"
          :model-value="fieldFilterText"
          @update:model-value="fieldFilterText = $event"
          class="member-search"
          :label="t('verein', 'Text')"
        />
      </div>

      <div class="category-filter">
        <button
          v-for="cat in categories"
          :key="cat.id"
          type="button"
          :class="['category-button', { active: category === cat.id }]"
          @click="category = cat.id"
        >
          {{ cat.label }} ({{ cat.count }})
        </button>
      </div>

      <!-- #75: tick members, then change them all at once (preview first) -->
      <div v-if="selectMode" class="bulk-bar">
        <span>{{ n('verein', '%n member selected', '%n members selected', selectedIds.length) }}</span>
        <NcButton variant="tertiary" :disabled="!selectableMembers.length" @click="selectAll">{{ t('verein', 'Select all shown') }}</NcButton>
        <NcButton variant="tertiary" :disabled="!selectedIds.length" @click="selectedIds = []">{{ t('verein', 'Clear selection') }}</NcButton>
        <!-- force-menu/force-name: with a single action NcActions would otherwise show it as an icon-only button without an icon -->
        <NcActions force-menu force-name variant="secondary" :menu-name="t('verein', 'Change selected')" :disabled="!selectedIds.length">
          <NcActionButton v-if="bulkFields.length" close-after-click @click="bulkAction = 'field'">{{ t('verein', 'Set an own field') }}</NcActionButton>
          <NcActionButton v-if="allGroups.length" close-after-click @click="bulkAction = 'group'">{{ t('verein', 'Add to a group') }}</NcActionButton>
          <NcActionButton v-if="!scoped" close-after-click @click="bulkAction = 'feeRate'">{{ t('verein', 'Set the fee category') }}</NcActionButton>
        </NcActions>
      </div>

      <div class="table-wrapper">
        <table class="members-table sticky-actions">
          <thead>
            <tr>
              <th v-if="selectMode" class="select-col">
                <input type="checkbox" :checked="allShownSelected" :aria-label="t('verein', 'Select all shown')" @change="$event.target.checked ? selectAll() : (selectedIds = [])">
              </th>
              <th v-if="anyPhoto" class="photo-col"><span class="hidden-visually">{{ t('verein', 'Photo') }}</span></th>
              <th :aria-sort="ariaSort('number')"><button type="button" class="sort-header" @click="setSort('number')">{{ t('verein', '#') }}<span class="sort-indicator" aria-hidden="true">{{ sortIndicator('number') }}</span></button></th>
              <th v-for="f in labelFields" :key="'cl' + f.id">{{ f.label }}</th>
              <th :aria-sort="ariaSort('name')"><button type="button" class="sort-header" @click="setSort('name')">{{ t('verein', 'Name') }}<span class="sort-indicator" aria-hidden="true">{{ sortIndicator('name') }}</span></button></th>
              <th :aria-sort="ariaSort('email')"><button type="button" class="sort-header" @click="setSort('email')">{{ t('verein', 'Email') }}<span class="sort-indicator" aria-hidden="true">{{ sortIndicator('email') }}</span></button></th>
              <th :aria-sort="ariaSort('phone')"><button type="button" class="sort-header" @click="setSort('phone')">{{ t('verein', 'Phone') }}<span class="sort-indicator" aria-hidden="true">{{ sortIndicator('phone') }}</span></button></th>
              <th :aria-sort="ariaSort('city')"><button type="button" class="sort-header" @click="setSort('city')">{{ t('verein', 'City') }}<span class="sort-indicator" aria-hidden="true">{{ sortIndicator('city') }}</span></button></th>
              <th :aria-sort="ariaSort('account')"><button type="button" class="sort-header" @click="setSort('account')">{{ t('verein', 'Account') }}<span class="sort-indicator" aria-hidden="true">{{ sortIndicator('account') }}</span></button></th>
              <th :aria-sort="ariaSort('age')"><button type="button" class="sort-header" @click="setSort('age')">{{ t('verein', 'Age') }}<span class="sort-indicator" aria-hidden="true">{{ sortIndicator('age') }}</span></button></th>
              <th :aria-sort="ariaSort('since')"><button type="button" class="sort-header" @click="setSort('since')">{{ t('verein', 'Member since') }}<span class="sort-indicator" aria-hidden="true">{{ sortIndicator('since') }}</span></button></th>
              <th v-if="groupOptions.length">{{ t('verein', 'Groups') }}</th>
              <th v-for="f in customListFields" :key="'cf' + f.id">{{ f.label }}</th>
              <th :aria-sort="ariaSort('position')"><button type="button" class="sort-header" @click="setSort('position')">{{ t('verein', 'Position') }}<span class="sort-indicator" aria-hidden="true">{{ sortIndicator('position') }}</span></button></th>
              <th>{{ t('verein', 'Actions') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="member in filteredMembers" :key="member.id" :class="{ editing: editingId === member.id }">
              <td v-if="selectMode" class="select-col">
                <input
                  v-if="member.editable !== false"
                  v-model="selectedIds"
                  type="checkbox"
                  :value="member.id"
                  :aria-label="t('verein', 'Select {name}', { name: displayName(member) })"
                >
              </td>
              <td v-if="anyPhoto" class="photo-col">
                <img v-if="member.photo" :src="photoUrl(member, true)" class="photo-thumb" alt="" loading="lazy">
              </td>
              <td>{{ member.memberNumber || member.id }}</td>
              <!-- fields with colored choices come first, they are meant to be seen at a glance (#83) -->
              <td v-for="f in labelFields" :key="'cl' + f.id"><ChoiceLabels :field="f" :value="(member.custom || {})[f.id]" /></td>
              <td>{{ displayName(member) }}</td>
              <td>{{ member.email }}</td>
              <td>{{ member.phone || '-' }}</td>
              <td>{{ member.city || '-' }}</td>
              <td>
                <span v-if="member.userId" :title="member.userId">{{ member.userDisplayName }}<span v-if="member.userExists === false" class="hint"> ({{ t('verein', 'account no longer exists') }})</span></span>
                <span v-else class="hint">–</span>
              </td>
              <td>{{ member.age !== null && member.age !== undefined ? n('verein', '%n year', '%n years', member.age) : '-' }}</td>
              <td>{{ member.membershipYears !== null && member.membershipYears !== undefined ? n('verein', '%n year', '%n years', member.membershipYears) : '-' }}</td>
              <td v-if="groupOptions.length">{{ (member.groups || []).join(', ') || '–' }}</td>
              <td v-for="f in customListFields" :key="'cf' + f.id">
                <!-- a row stays one line high: the beginning of a long text, all of it as the tooltip -->
                <div v-if="f.type === 'longtext' && (member.custom || {})[f.id]" class="long-text-cell" :title="member.custom[f.id]">{{ member.custom[f.id] }}</div>
                <template v-else>{{ formatFieldValue(f.type, (member.custom || {})[f.id]) }}</template>
              </td>
              <td>
                <!-- position plus the status where it is not simply "active" (one column less, so the list fits) -->
                <div class="status-cell">
                <span :class="['role-badge', member.role]">{{ roleLabel(member.role) }}</span>
                <small v-if="member.office" class="office">{{ member.office }}</small>
                <span v-if="member.deceased" class="status-badge deceased">{{ t('verein', 'Deceased') }}</span>
                <span v-if="member.anonymizedAt" class="status-badge anonymized" :title="t('verein', 'Personal data was permanently removed')">{{ t('verein', 'Anonymized') }}</span>
                <span v-else-if="member.isFormer" class="status-badge former">{{ t('verein', 'Former') }}</span>
                <span
                  v-else-if="member.deactivated"
                  class="status-badge deactivated"
                  :title="t('verein', 'No fees, no calendar events and no automatic permissions until the member is activated again')"
                >{{ t('verein', 'Deactivated') }}</span>
                <span v-if="member.payerMemberId" class="status-badge honorary">{{ t('verein', 'Paid by {name}', { name: payerName(member) }) }}</span>
                <span v-if="member.honoraryMember" class="status-badge honorary">{{ member.honoraryPaysFee ? t('verein', 'Honorary member (pays)') : t('verein', 'Honorary member') }}</span>
                <span v-if="member.foundingMember" class="status-badge founding" :title="t('verein', 'Founding member')">★</span>
                </div>
              </td>
              <td>
                <!-- Edit stays visible, everything else goes into the "…" menu so a row stays one line high -->
                <div class="actions">
                  <NcButton v-if="canManage && member.editable !== false" @click="startEdit(member)" variant="secondary">
                    {{ t('verein', 'Edit') }}
                  </NcButton>
                  <NcActions force-menu :aria-label="t('verein', 'More actions for {name}', { name: displayName(member) })" :disabled="loading">
                    <NcActionButton
                      v-if="canManage && canManageRoles && member.deactivated"
                      close-after-click
                      @click="activateMember(member.id)"
                    >
                      {{ t('verein', 'Activate') }}
                    </NcActionButton>
                    <NcActionButton
                      v-else-if="canManage && canManageRoles"
                      close-after-click
                      @click="deactivateMember(member.id)"
                    >
                      {{ t('verein', 'Deactivate') }}
                    </NcActionButton>
                    <NcActionButton
                      v-if="canManage && member.editable !== false && canSendWelcome && member.email"
                      close-after-click
                      @click="sendWelcome(member)"
                    >
                      {{ t('verein', 'Send membership confirmation') }}
                    </NcActionButton>
                    <NcActionButton
                      v-if="canManage && member.editable !== false && canSendWelcome"
                      close-after-click
                      @click="downloadWelcomePdf(member)"
                    >
                      {{ t('verein', 'Membership confirmation as PDF') }}
                    </NcActionButton>
                    <NcActionButton
                      close-after-click
                      :description="t('verein', 'All data stored about this person in this club, as a JSON file (right of access, Art. 15 GDPR)')"
                      @click="exportMember(member)"
                    >
                      {{ t('verein', 'Personal data export') }}
                    </NcActionButton>
                    <NcActionButton
                      v-if="canManage && member.editable !== false"
                      close-after-click
                      @click="removeTarget = member"
                    >
                      {{ t('verein', 'Remove from club') }}
                    </NcActionButton>
                    <NcActionButton
                      v-if="canManageRoles && member.isFormer && !member.anonymizedAt"
                      close-after-click
                      :description="t('verein', 'Remove personal data irreversibly (only once the person has left every club or is deceased)')"
                      @click="anonymizeTarget = member"
                    >
                      {{ t('verein', 'Anonymize') }}
                    </NcActionButton>
                  </NcActions>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <p v-if="filteredMembers.length === 0" class="empty-state">{{ (searchQuery.trim() || groupFilter || fieldFilterCondition) ? t('verein', 'No members found') : t('verein', 'No members in this category') }}</p>
    </div>

    <RemoveMemberDialog
      :member="removeTarget"
      @close="removeTarget = null"
      @done="memberRemoved"
    />

    <AnonymizeDialog
      :member="anonymizeTarget"
      @close="anonymizeTarget = null"
      @done="anonymizeTarget = null; fetchMembers()"
    />

    <BulkDialog
      :action="bulkAction"
      :member-ids="selectedIds"
      :fields="bulkFields"
      :groups="allGroups"
      :fee-rates="feeRateOptions"
      @close="bulkAction = null"
      @done="bulkDone"
    />
  </div>
</template>

<script>
import { ref, reactive, computed, onMounted, nextTick, watch } from 'vue'
import { api } from '../api'
import { confirmAction } from '../confirm'
import { matchesMemberSearch } from '../memberSearch'
import { showSuccess, showError, showWarning, getFilePickerBuilder } from '@nextcloud/dialogs'
import { extractErrorMessage } from '../errorMessage'
import { t, n, getLanguage } from '@nextcloud/l10n'
import { formatMoney, formatDate } from '../format'
import { hasAgeTiers, intervalLabel } from '../feeRates'
import { MAX_TEXT, MAX_LONG_TEXT, formatFieldValue, customValues, valueList, hasColors, fieldFilterOptions, matchesFieldFilter } from '../customFields'
import { absoluteUrl } from '../absoluteUrl'
import { currentClub, can, clubState } from '../store/club'
import ChoiceLabels from './ChoiceLabels.vue'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcSelectUsers from '@nextcloud/vue/components/NcSelectUsers'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import ExportButtons from './ExportButtons.vue'
import AnonymizeDialog from './AnonymizeDialog.vue'
import RemoveMemberDialog from './RemoveMemberDialog.vue'
import MemberImport from './MemberImport.vue'
import BulkDialog from './BulkDialog.vue'

const emptyFormData = () => ({
  salutation: null,
  firstName: '',
  name: '',
  birthDate: '',
  street: '',
  postalCode: '',
  city: '',
  email: '',
  joinDate: '',
  leaveDate: '',
  leaveUnknown: false,
  lockedFields: [],
  role: 'member',
  foundingMember: false,
  feeExemptJoinYear: false,
  honoraryMember: false,
  honoraryPaysFee: false,
  mandateOnPaper: false,
  payerMemberId: '',
  deceased: false,
  phone: '',
  gender: null,
  iban: '',
  bic: '',
  mandateReference: '',
  memberNumber: '',
  office: null,
  custom: {},
  mandateDate: '',
  mandateFile: '',
  userId: '',
  feeRateId: null
})

export default {
  name: 'Members',
  components: {
    ChoiceLabels,
    NcActionButton,
    NcActions,
    NcButton,
    NcCheckboxRadioSwitch,
    NcTextArea,
    NcTextField,
    NcSelect,
    NcSelectUsers,
    NcNoteCard,
    ExportButtons,
    AnonymizeDialog,
    RemoveMemberDialog,
    MemberImport,
    BulkDialog
  },
  setup() {
    const members = ref([])
    const loading = ref(false)
    const editingId = ref(null)
    const alertError = ref('')
    const alertErrors = ref([])
    const alertCard = ref(null)
    watch(alertCard, card => card?.$el.scrollIntoView({ block: 'nearest' }))
    const category = ref('active')

    const roleOptions = [
      { id: 'member', label: t('verein', 'Member') },
      { id: 'admin', label: t('verein', 'Board') },
      { id: 'treasurer', label: t('verein', 'Treasurer') }
    ]

    // the stored value stays German (it is printed in letters); only the label is translated
    const salutationOptions = [
      { id: 'Herr', label: t('verein', 'Mr') },
      { id: 'Frau', label: t('verein', 'Ms') },
      { id: 'Divers', label: t('verein', 'Mx') },
      { id: 'Firma', label: t('verein', 'Company') }
    ]

    const formData = reactive(emptyFormData())
    const canManage = computed(() => can('verein.member.manage'))
    const canManageRoles = computed(() => can('verein.role.manage'))

    // who can pay for this member: active members who do not have a payer themselves
    const payerOptions = computed(() => members.value
      .filter(m => m.id !== editingId.value && !m.isFormer && !m.deactivated && !m.payerMemberId)
      .map(m => ({ id: m.id, label: m.fullName }))
      .sort((a, b) => a.label.localeCompare(b.label)))
    const payerName = (member) => members.value.find(m => m.id === member.payerMemberId)?.fullName || ('#' + member.payerMemberId)

    // fee categories of the current club, for the membership section
    const feeRateOptions = computed(() =>
      (currentClub.value?.feeRates || []).map(r => ({
        id: r.id,
        label: r.name + ' (' + (hasAgeTiers(r) ? t('verein', 'by age') : formatMoney(r.amount)) + ', ' + intervalLabel(r.billingInterval) + ')' + (r.isDefault ? ' – ' + t('verein', 'default') : '')
      }))
    )

    // Link to a Nextcloud account
    const selectedUser = ref(null)
    const userOptions = ref([])
    let userSearchTimer = null

    const runUserSearch = async (query) => {
      try {
        const response = await api.get('members/users', { params: { query } })
        userOptions.value = (response.data.users || []).map(u => ({
          ...u,
          subname: u.linkedTo
            ? t('verein', '{id} – already linked to {name}', { id: u.id, name: u.linkedTo })
            : (u.linked ? t('verein', '{id} – already linked to a person in another club', { id: u.id }) : u.id)
        }))
      } catch (error) {
        userOptions.value = []
      }
    }

    const onUserSearch = (query) => {
      if (userSearchTimer) clearTimeout(userSearchTimer)
      if (!query || query.trim().length < 2) return
      userSearchTimer = setTimeout(() => runUserSearch(query.trim()), 300)
    }

    const setSelectedUserFrom = (m) => {
      selectedUser.value = m?.userId
        ? { id: m.userId, user: m.userId, displayName: m.userDisplayName || m.userId, subname: m.userId }
        : null
    }

    const onUserPicked = (user) => {
      if (user && user.linked && !user.linkedToId) {
        showError(t('verein', '{user} is already linked to a person in another club', { user: user.displayName }))
        setSelectedUserFrom(formData)
        return
      }
      if (user && user.linkedToId && user.linkedToId !== editingId.value) {
        showError(t('verein', '{user} is already linked to {name}', { user: user.displayName, name: user.linkedTo }))
        setSelectedUserFrom(formData)
        return
      }
      formData.userId = user ? user.id : ''
    }

    // "Add existing person from another club"
    const lookupQuery = ref('')
    const lookupJoinDate = ref('')
    const lookupResults = ref([])
    const lookupDone = ref(false)
    let lookupTimer = null

    const onLookupInput = (value) => {
      lookupQuery.value = value
      lookupDone.value = false
      if (lookupTimer) clearTimeout(lookupTimer)
      if (value.trim().length < 2) {
        lookupResults.value = []
        return
      }
      lookupTimer = setTimeout(async () => {
        try {
          const response = await api.get('members/lookup', { params: { query: value.trim() } })
          lookupResults.value = response.data.members || []
        } catch (error) {
          lookupResults.value = []
        } finally {
          lookupDone.value = true
        }
      }, 300)
    }

    const attachExisting = async (person) => {
      loading.value = true
      try {
        await api.post('memberships', {
          memberId: person.id,
          joinDate: lookupJoinDate.value,
          role: 'member'
        })
        showSuccess(t('verein', '{name} was added to the club', { name: person.fullName }))
        lookupQuery.value = ''
        lookupResults.value = []
        lookupJoinDate.value = ''
        await fetchMembers()
      } catch (error) {
        showError(extractErrorMessage(error, t('verein', 'Person could not be added')))
      } finally {
        loading.value = false
      }
    }

    // Signed mandate PDFs live in the club's team folder in Nextcloud Files
    const pickMandateFile = async () => {
      try {
        const start = currentClub.value?.documentsPath || '/'
        const path = await getFilePickerBuilder(t('verein', 'Choose signed SEPA mandate'))
          .setMultiSelect(false)
          .setMimeTypeFilter(['application/pdf', 'image/jpeg', 'image/png'])
          .startAt(start)
          .allowDirectories(false)
          .build()
          .pick()
        if (path) formData.mandateFile = path
      } catch (error) {
        // dialog closed without a selection
      }
    }

    const mandateFileUrl = (path) => {
      const idx = path.lastIndexOf('/')
      const dir = idx > 0 ? path.slice(0, idx) : '/'
      const file = path.slice(idx + 1)
      return absoluteUrl('/apps/files/files?dir=' + encodeURIComponent(dir) + '&openfile=true&scrollto=' + encodeURIComponent(file))
    }

    // the club's own fields (form, list columns)
    const customFields = ref([])
    const customListFields = computed(() => customFields.value.filter(f => f.showInList && !hasColors(f)))
    const labelFields = computed(() => customFields.value.filter(f => f.showInList && hasColors(f)))
    // fields without a section first, then one group per section in the order of their fields
    const customGroups = computed(() => {
      const groups = new Map([['none', { key: 'none', name: null, fields: [] }]])
      for (const f of customFields.value) {
        const key = f.sectionId ? 's' + f.sectionId : 'none'
        if (!groups.has(key)) groups.set(key, { key, name: f.sectionName || '', fields: [] })
        groups.get(key).fields.push(f)
      }
      return [...groups.values()].filter(g => g.fields.length)
    })
    // a field the user may not change is not marked as required: they cannot fill it in anyway
    const fieldLabel = (f) => (f.required && f.editable && f.type !== 'checkbox') ? f.label + ' *' : f.label
    const loadCustomFields = async () => {
      try {
        customFields.value = (await api.get('custom-fields')).data.data || []
      } catch (e) {
        customFields.value = []
      }
    }

    onMounted(async () => {
      loadGroups()
      loadCustomFields()
      await fetchMembers()
    })

    const fetchMembers = async () => {
      loading.value = true
      try {
        const response = await api.get('members')
        members.value = response.data.members || []
      } catch (error) {
        console.error('Error fetching members:', error)
        showError(extractErrorMessage(error, t('verein', 'Error loading the members')))
      } finally {
        loading.value = false
      }
    }

    const categories = computed(() => {
      const active = members.value.filter(m => !m.isFormer).length
      const former = members.value.filter(m => m.isFormer).length
      return [
        { id: 'active', label: t('verein', 'Active'), count: active },
        { id: 'former', label: t('verein', 'Former'), count: former },
        { id: 'all', label: t('verein', 'All'), count: members.value.length }
      ]
    })

    const genderOptions = [
      { id: 'M', label: t('verein', 'Male') },
      { id: 'W', label: t('verein', 'Female') },
      { id: 'D', label: t('verein', 'Non-binary') },
      { id: 'O', label: t('verein', 'Not specified') },
    ]
    const allGroups = ref([])
    const newMemberGroups = ref([])
    // a department head (role limited to groups): new members go into one of their groups, no import, no other clubs
    const scoped = computed(() => Array.isArray(currentClub.value?.memberScope?.manage))
    // fields the server will not change for this user (MemberController::lockedFields()); for a new member derived from the permissions
    const lockedFields = computed(() => {
      if (editingId.value) return formData.lockedFields || []
      const locked = []
      if (!canManageRoles.value) locked.push('role', 'userId')
      if (scoped.value) {
        locked.push('feeRateId', 'honoraryMember', 'honoraryPaysFee', 'feeExemptJoinYear', 'payerMemberId')
        if (!can('verein.member.bank')) locked.push('iban', 'bic', 'mandateReference', 'mandateDate', 'mandateFile', 'mandateOnPaper')
      }
      return locked
    })
    const isLocked = (field) => lockedFields.value.includes(field)
    const sharedLocked = computed(() => !!editingId.value && isLocked('email') && isLocked('iban'))
    const loadGroups = async () => {
      if (!canManage.value) return
      try {
        allGroups.value = (await api.get('groups')).data.data
      } catch (e) {
        allGroups.value = []
      }
    }
    // the member exists by now, so a group that fails is reported without losing the rest
    const addToGroups = async (memberId, joinDate, groups) => {
      const d = new Date()
      const today = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
      for (const group of groups) {
        try {
          await api.post(`groups/${group.id}/members`, { memberId, joinedOn: String(joinDate || today).substring(0, 10) })
        } catch (error) {
          showError(extractErrorMessage(error, t('verein', 'The member could not be added to group {name}', { name: group.name })))
        }
      }
      newMemberGroups.value = []
    }
    const canSendWelcome = computed(() => !!(currentClub.value?.welcomeSubject && currentClub.value?.welcomeBody))
    const sendWelcomeOnCreate = ref(false)
    const postWelcome = async (id) => {
      try {
        await api.post(`members/${id}/welcome-mail`, {})
        showSuccess(t('verein', 'Membership confirmation sent'))
      } catch (error) {
        showError(extractErrorMessage(error, t('verein', 'The membership confirmation could not be sent')))
      }
    }
    // the club's offices to choose from (Club tab); an office no longer on the list stays selectable for the member who has it
    const officeOptions = computed(() => {
      const list = [...(currentClub.value?.offices || [])]
      if (formData.office && !list.includes(formData.office)) list.push(formData.office)
      return list
    })
    const downloadWelcomePdf = async (member) => {
      try {
        const response = await api.get(`members/${member.id}/welcome-pdf`, { responseType: 'blob' })
        const url = URL.createObjectURL(response.data)
        const a = document.createElement('a')
        a.href = url
        a.download = t('verein', 'membership-confirmation_{number}.pdf', { number: member.memberNumber || member.id })
        a.click()
        URL.revokeObjectURL(url)
      } catch (error) {
        // the error body arrives as a Blob because of responseType
        let message = t('verein', 'The PDF could not be created')
        try {
          message = JSON.parse(await error.response.data.text()).message || message
        } catch (e) {
          // keep the generic message
        }
        showError(message)
      }
    }
    const sendWelcome = async (member) => {
      if (!(await confirmAction(t('verein', 'Send membership confirmation'), t('verein', 'Send the membership confirmation to {email}?', { email: member.email }), { labelConfirm: t('verein', 'Send') }))) return
      await postWelcome(member.id)
    }
    const searchQuery = ref('')
    const groupFilter = ref(null)
    // filter by an own field: which field, the condition (fieldFilterOptions()) and the text for "contains"
    const fieldFilterId = ref(null)
    const fieldFilterCondition = ref(null)
    const fieldFilterText = ref('')
    const fieldFilterField = computed(() => customFields.value.find(f => f.id === fieldFilterId.value) || null)
    const fieldFilterConditions = computed(() => fieldFilterOptions(fieldFilterField.value))
    watch(fieldFilterId, () => {
      fieldFilterCondition.value = null
      fieldFilterText.value = ''
    })
    const groupOptions = computed(() => [...new Set(members.value.flatMap(m => m.groups || []))].sort((a, b) => a.localeCompare(b)))

    const filteredMembers = computed(() => {
      let list = members.value
      if (category.value === 'active') list = list.filter(m => !m.isFormer)
      if (category.value === 'former') list = list.filter(m => m.isFormer)
      if (groupFilter.value) list = list.filter(m => (m.groups || []).includes(groupFilter.value))
      if (fieldFilterField.value && fieldFilterCondition.value) {
        list = list.filter(m => matchesFieldFilter(m, fieldFilterField.value, fieldFilterCondition.value, fieldFilterText.value))
      }
      return sortMembers(list.filter(m => matchesMemberSearch(m, searchQuery.value)))
    })

    // #70: a click on a column heading sorts by it, a second click reverses; remembered in this browser
    const SORT_STORAGE_KEY = 'verein.members.sort'
    const sortColumns = {
      number: m => m.memberNumber || String(m.id),
      name: m => [m.name || '', m.firstName || ''],
      email: m => m.email || '',
      phone: m => m.phone || '',
      city: m => m.city || '',
      account: m => m.userDisplayName || m.userId || '',
      age: m => m.age,
      since: m => m.membershipYears,
      position: m => roleLabel(m.role),
    }
    const loadSort = () => {
      try {
        const stored = JSON.parse(window.localStorage.getItem(SORT_STORAGE_KEY) || 'null')
        if (stored && sortColumns[stored.key] && (stored.dir === 1 || stored.dir === -1)) return stored
      } catch (e) {
        // nothing usable stored
      }
      return { key: 'name', dir: 1 }
    }
    const sort = ref(loadSort())
    const setSort = (key) => {
      sort.value = sort.value.key === key ? { key, dir: -sort.value.dir } : { key, dir: 1 }
      try {
        window.localStorage.setItem(SORT_STORAGE_KEY, JSON.stringify(sort.value))
      } catch (e) {
        // storage not available: sorting still works until the page is reloaded
      }
    }
    const ariaSort = (key) => sort.value.key === key ? (sort.value.dir === 1 ? 'ascending' : 'descending') : 'none'
    const sortIndicator = (key) => sort.value.key === key ? (sort.value.dir === 1 ? ' ▲' : ' ▼') : ''
    const collator = new Intl.Collator(getLanguage(), { numeric: true, sensitivity: 'base' })
    const isEmpty = (v) => v === null || v === undefined || v === ''
    const compareValues = (a, b) => {
      if (Array.isArray(a)) {
        for (let i = 0; i < a.length; i++) {
          const c = compareValues(a[i], b[i])
          if (c !== 0) return c
        }
        return 0
      }
      if (typeof a === 'number' && typeof b === 'number') return a - b
      return collator.compare(String(a), String(b))
    }
    const sortMembers = (list) => {
      const { key, dir } = sort.value
      const value = sortColumns[key] || sortColumns.name
      return [...list].sort((x, y) => {
        const a = value(x)
        const b = value(y)
        // members without a value come last in either direction
        if (isEmpty(a) !== isEmpty(b)) return isEmpty(a) ? 1 : -1
        const c = isEmpty(a) ? 0 : compareValues(a, b) * dir
        return c !== 0 ? c : (compareValues(sortColumns.name(x), sortColumns.name(y)) || x.id - y.id)
      })
    }

    // #69: member photos, one per club; the address carries the photo's hash so the browser may keep it
    const anyPhoto = computed(() => members.value.some(m => m.photo))
    const clubShowsPhotos = computed(() => (currentClub.value?.addressBookFields || []).includes('photo'))
    const photoUrl = (member, thumb) => absoluteUrl(`/apps/verein/members/${member.id}/photo`)
      + `?clubId=${clubState.currentId}&v=${member.photo}` + (thumb ? '&size=thumb' : '')
    const photoInput = ref(null)
    const photoBusy = ref(false)
    const applyPhoto = (memberId, state) => {
      if (editingId.value === memberId) Object.assign(formData, state)
      const listed = members.value.find(m => m.id === memberId)
      if (listed) Object.assign(listed, state)
    }
    const photoRequest = async (request, success) => {
      const memberId = editingId.value
      photoBusy.value = true
      try {
        const response = await request(memberId)
        applyPhoto(memberId, response.data.data)
        if (success) showSuccess(success)
      } catch (error) {
        showError(extractErrorMessage(error, t('verein', 'The photo could not be saved')))
      } finally {
        photoBusy.value = false
      }
    }
    const uploadPhoto = async (event) => {
      const file = event.target.files?.[0]
      event.target.value = ''
      if (!file) return
      const data = new FormData()
      data.append('photo', file)
      await photoRequest(id => api.post(`members/${id}/photo`, data), t('verein', 'Photo saved'))
    }
    const removePhoto = async () => {
      if (!(await confirmAction(t('verein', 'Remove photo'), t('verein', 'Remove the photo of this member? It also disappears from the address book at the next sync.'), { labelConfirm: t('verein', 'Remove'), severity: 'error' }))) return
      await photoRequest(id => api.delete(`members/${id}/photo`), t('verein', 'Photo removed'))
    }
    const setPhotoInAddressBook = async (on) => {
      await photoRequest(id => api.put(`members/${id}/photo/address-book`, { inAddressBook: on ? 1 : 0 }), null)
    }

    // "Mustermann, Max" (#70): easier to scan in a long list than "Mr Max Mustermann"
    const displayName = (member) => member.firstName ? member.name + ', ' + member.firstName : member.name

    const saveMember = async () => {
      loading.value = true
      alertError.value = ''
      alertErrors.value = []
      try {
        // the own fields go as JSON: the API sends form fields, an object would arrive as "[object Object]"
        const { custom, lockedFields: _locked, revision, photo: _photo, photoInAddressBook: _photoShared, ...fields } = formData
        // only the fields the user may change (the server ignores the others anyway)
        const editable = Object.fromEntries(Object.entries(custom || {}).filter(([id]) => customFields.value.some(f => String(f.id) === id && f.editable)))
        const payload = { ...fields, customFields: JSON.stringify(editable) }
        if (!editingId.value && scoped.value) {
          if (!newMemberGroups.value.length) {
            alertError.value = t('verein', 'Please choose one of your groups for the new member')
            return
          }
          payload.groupId = newMemberGroups.value[0].id
        }
        const response = editingId.value
          // refused (412) if someone else changed the member since the form was filled (#68)
          ? await api.put(`members/${editingId.value}`, payload, revision ? { headers: { 'If-Match': `"${revision}"` } } : undefined)
          : await api.post('members', payload)

        if (response.data.status === 'error') {
          alertError.value = response.data.message
          alertErrors.value = response.data.errors || []
        } else {
          showSuccess(editingId.value ? t('verein', 'Member updated') : t('verein', 'Member added'))
          const account = response.data.account
          if (account) (account.type === 'success' ? showSuccess : showWarning)(account.message, { timeout: 15000 })
          // a department head's first group was already set when the member was created
          const more = scoped.value ? newMemberGroups.value.slice(1) : newMemberGroups.value
          if (!editingId.value && more.length) await addToGroups(response.data.data.id, formData.joinDate, more)
          if (!editingId.value) newMemberGroups.value = []
          if (!editingId.value && sendWelcomeOnCreate.value && formData.email) await postWelcome(response.data.data.id)
          sendWelcomeOnCreate.value = false
          cancelEdit()
          await fetchMembers()
        }
      } catch (error) {
        const data = error.response?.data
        alertError.value = data?.message || error.message || t('verein', 'Error saving the member')
        alertErrors.value = data?.errors || []
        console.error('Error saving member:', error)
      } finally {
        loading.value = false
      }
    }

    const showForm = ref(false)
    const formSection = ref(null)
    const revealForm = () => {
      alertError.value = ''
      showForm.value = true
      nextTick(() => formSection.value?.scrollIntoView({ behavior: 'smooth', block: 'start' }))
    }

    // The API sends null for empty fields; NcTextField renders nothing at all for a null value
    // (the BIC and mandate reference fields disappeared), so empty fields get the form's default instead.
    const fillForm = (member) => {
      const defaults = emptyFormData()
      Object.assign(formData, defaults, member)
      for (const key of Object.keys(defaults)) {
        if (formData[key] === null || formData[key] === undefined) formData[key] = defaults[key]
      }
      formData.custom = customValues(member)
      // a multiple selection is a list in the form (stored as JSON)
      for (const f of customFields.value) {
        if (f.type === 'multiselect') formData.custom[f.id] = valueList(formData.custom[f.id])
      }
    }

    const startAdd = () => {
      cancelEdit()
      revealForm()
    }

    const startEdit = async (member) => {
      editingId.value = member.id
      revealForm()
      fillForm(member)
      setSelectedUserFrom(member)
      userOptions.value = []

      try {
        const response = await api.getMember(member.id)
        const latest = response.data?.data || response.data?.member
        if (latest) {
          fillForm(latest)
          setSelectedUserFrom(latest)
        }
        // Suggest matching Nextcloud accounts by the member's name
        if (!formData.userId) runUserSearch(formData.name)
      } catch (error) {
        console.error('Error loading member details:', error)
        showError(extractErrorMessage(error, t('verein', 'Error loading the member')))
      }
    }

    function cancelEdit() {
      alertError.value = ''
      showForm.value = false
      editingId.value = null
      Object.assign(formData, emptyFormData())
      selectedUser.value = null
      userOptions.value = []
    }

    const removeTarget = ref(null)
    const memberRemoved = async (id) => {
      removeTarget.value = null
      if (editingId.value === id) cancelEdit()
      await fetchMembers()
    }

    const deactivateMember = async (id) => {
      if (!(await confirmAction(t('verein', 'Deactivate member'), t('verein', 'Deactivate this member? They are no longer included in fees and SEPA collections, their birthday and anniversary events are hidden and the permissions derived from their position are suspended. Nothing is deleted; “Activate” restores everything.'), { labelConfirm: t('verein', 'Deactivate'), severity: 'warning' }))) return

      loading.value = true
      try {
        await api.post(`members/${id}/deactivate`)
        showSuccess(t('verein', 'Member deactivated'))
        await fetchMembers()
      } catch (error) {
        console.error('Error deactivating member:', error)
        showError(extractErrorMessage(error, t('verein', 'Error deactivating the member')))
      } finally {
        loading.value = false
      }
    }

    const activateMember = async (id) => {
      loading.value = true
      try {
        await api.post(`members/${id}/activate`)
        showSuccess(t('verein', 'Member activated'))
        await fetchMembers()
      } catch (error) {
        console.error('Error activating member:', error)
        showError(extractErrorMessage(error, t('verein', 'Error activating the member')))
      } finally {
        loading.value = false
      }
    }

    const showImport = ref(false)

    // #75: selection for changes to many members at once; only members the user may edit can be ticked
    const selectMode = ref(false)
    const selectedIds = ref([])
    const bulkAction = ref(null)
    const selectableMembers = computed(() => filteredMembers.value.filter(m => m.editable !== false))
    const allShownSelected = computed(() => selectableMembers.value.length > 0 && selectableMembers.value.every(m => selectedIds.value.includes(m.id)))
    const selectAll = () => {
      selectedIds.value = [...new Set([...selectedIds.value, ...selectableMembers.value.map(m => m.id)])]
    }
    const toggleSelectMode = () => {
      selectMode.value = !selectMode.value
      selectedIds.value = []
    }
    const bulkFields = computed(() => customFields.value.filter(f => f.editable))
    const bulkDone = async () => {
      bulkAction.value = null
      selectedIds.value = []
      await fetchMembers()
    }

    // member row whose anonymize confirmation is open (null = closed)
    const anonymizeTarget = ref(null)

    // Art. 15 GDPR information for a person who cannot use "Meine Daten" themselves
    const exportMember = async (member) => {
      try {
        const response = await api.get(`members/${member.id}/export`, { responseType: 'blob' })
        const url = URL.createObjectURL(response.data)
        const link = document.createElement('a')
        link.href = url
        link.download = t('verein', 'member-data-{id}.json', { id: member.id })
        document.body.appendChild(link)
        link.click()
        link.remove()
        setTimeout(() => URL.revokeObjectURL(url), 1000)
      } catch (error) {
        // the error body arrives as a Blob because of responseType
        let message = t('verein', 'Personal data export failed')
        try {
          message = JSON.parse(await error.response.data.text()).message || message
        } catch (e) {
          // keep the generic message
        }
        showError(message)
      }
    }

    const roleLabel = (role) => {
      return roleOptions.find(r => r.id === role)?.label || role
    }

    return {
      t,
      n,
      formatMoney,
      formatDate,
      members,
      loading,
      editingId,
      formData,
      roleOptions,
      officeOptions,
      downloadWelcomePdf,
      salutationOptions,
      category,
      categories,
      searchQuery,
      currentClub,
      canSendWelcome,
      sendWelcomeOnCreate,
      sendWelcome,
      genderOptions,
      allGroups,
      newMemberGroups,
      scoped,
      isLocked,
      sharedLocked,
      groupFilter,
      fieldFilterId,
      fieldFilterCondition,
      fieldFilterText,
      fieldFilterField,
      fieldFilterConditions,
      groupOptions,
      payerOptions,
      payerName,
      filteredMembers,
      setSort,
      ariaSort,
      anyPhoto,
      clubShowsPhotos,
      photoUrl,
      photoInput,
      photoBusy,
      uploadPhoto,
      removePhoto,
      setPhotoInAddressBook,
      sortIndicator,
      customFields,
      customListFields,
      labelFields,
      customGroups,
      fieldLabel,
      formatFieldValue,
      MAX_TEXT,
      MAX_LONG_TEXT,
      displayName,
      roleLabel,
      saveMember,
      startEdit,
      startAdd,
      showForm,
      formSection,
      cancelEdit,
      removeTarget,
      memberRemoved,
      deactivateMember,
      activateMember,
      anonymizeTarget,
      showImport,
      selectMode,
      selectedIds,
      bulkAction,
      selectableMembers,
      allShownSelected,
      selectAll,
      toggleSelectMode,
      bulkFields,
      bulkDone,
      exportMember,
      fetchMembers,
      canManage,
      canManageRoles,
      feeRateOptions,
      selectedUser,
      userOptions,
      onUserSearch,
      onUserPicked,
      lookupQuery,
      lookupJoinDate,
      lookupResults,
      lookupDone,
      onLookupInput,
      attachExisting,
      pickMandateFile,
      mandateFileUrl,
      alertError,
      alertErrors,
      alertCard
    }
  }
}
</script>

<style scoped lang="scss">
.members-container {
  /* Use full width on all screens with responsive padding */
  width: 100%;
  display: flex;
  flex-direction: column;
  gap: 2rem;
}

.form-section,
.table-section {
  background: var(--color-main-background);
  border-radius: 12px;
  padding: 24px;
  margin-bottom: 20px;
  border: 1px solid var(--color-border);

  @media (max-width: 600px) {
    padding: 16px 12px;
  }
  box-shadow: 0 2px 8px var(--color-box-shadow, rgba(0, 0, 0, 0.1));

  h2 {
    margin-top: 0;
    margin-bottom: 16px;
    font-size: 18px;
    color: var(--color-text);
  }
}

.section-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 12px;
  margin-bottom: 16px;

  h2 {
    margin: 0;
    font-size: 18px;
    color: var(--color-text);
  }
}

.export-buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.member-form {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
  gap: 12px;
  align-items: end;

  /* NcSelect brings a min-width of 260px, wider than a grid cell: it overlapped the next field */
  :deep(.v-select.select) {
    min-width: 0;
    width: 100%;
    /* its bottom margin put selects 4px higher than the text fields next to them (issue #47) */
    margin-bottom: 0;
  }

  /* One height for every field (issue #47): Nextcloud draws text fields 30px inside a 34px frame, selects at 34px and the
     multiple and account selects at 42px. */
  > :deep(.input-field) .input-field__main-wrapper { padding-block: 0; }
  > :deep(.input-field) .input-field__input { height: var(--default-clickable-area); }
  /* A single select (and the account select) draws its outline with the search field inside it, also 30px in a 34px
     frame - the same correction, or it looks 4px lower than the text fields next to it (issue #47, measured in Firefox
     and Chromium on the visible outline, not the outer box). */
  :deep(.v-select.vs--single .input-field__main-wrapper) { padding-block: 0; }
  :deep(.v-select.vs--single .input-field__input) { height: var(--default-clickable-area); }
  /* as specific as Nextcloud's own rule (.nc-select.v-select.select.vs--multiple ...), or it loses */
  :deep(.nc-select.v-select.select.vs--multiple .vs__dropdown-toggle) {
    min-height: var(--default-clickable-area);
    padding-block: 0;
    border-width: 0;
  }
  :deep(.vs--multiple .vs__selected-options) {
    min-height: var(--default-clickable-area);
    align-items: center;
  }
  /* the account select raises the clickable area to 42px for avatars */
  .account-link :deep(.vs__search .input-field__main-wrapper) { --default-clickable-area: 34px; }

  .date-field .form-input { width: 100%; }
  .long-text-field { grid-column: 1 / -1; }
}

.form-subheader {
  grid-column: 1 / -1;
  margin: 8px 0 -4px;
  font-size: 13px;
  font-weight: 600;
  text-transform: uppercase;
  color: var(--color-text-secondary);

  &:first-child {
    margin-top: 0;
  }
}

.lookup-box {
  margin-bottom: 20px;
  padding-bottom: 16px;
  border-bottom: 1px solid var(--color-border);
  display: grid;
  gap: 12px;

  > .input-field { max-width: 480px; }
}

.lookup-results {
  list-style: none;
  margin: 0;
  padding: 0;

  li {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 8px;
    padding: 6px 0;
    border-bottom: 1px solid var(--color-border);
  }
}

.mandate-file {
  grid-column: 1 / -1;
  display: flex;
  flex-direction: column;
  gap: 4px;

  > span {
    font-size: 13px;
    color: var(--color-text-secondary);
  }
}

.mandate-file-row {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}

.hint {
  color: var(--color-text-maxcontrast);
}

.account-link {
  grid-column: 1 / -1;

  > :first-child { max-width: 480px; }
}
/* "Adults (€60.00) – default" does not fit into one cell */
@media (min-width: 900px) {
  .fee-rate-select { grid-column: span 2; }
}

.form-error {
  grid-column: 1 / -1;
}

.form-actions {
  grid-column: 1 / -1;
  display: flex;
  gap: 8px;
}

.date-field,
.checkbox-field {
  display: flex;
  flex-direction: column;
  gap: 4px;
  font-size: 13px;
  color: var(--color-text-secondary);
}

.checkbox-field {
  flex-direction: row;
  align-items: center;
  gap: 8px;
  padding-bottom: 8px;

  span {
    color: var(--color-text);
    font-size: 14px;
  }
}

.form-input {
  padding: 8px 12px;
  border: 1px solid var(--color-border);
  border-radius: 4px;
  background: var(--color-main-background);
  color: var(--color-text);
  font-size: 14px;

  &:focus {
    outline: none;
    border-color: var(--color-primary);
    box-shadow: 0 0 0 2px var(--color-primary-light);
  }
}

.member-search {
  max-width: 420px;
  margin-bottom: 12px;
}

.field-filter {
  display: flex;
  flex-wrap: wrap;
  gap: 0 12px;
  align-items: flex-end;
}
.field-filter .member-search {
  flex: 1 1 200px;
}

.category-filter {
  display: flex;
  gap: 8px;
  margin-bottom: 16px;
  flex-wrap: wrap;
}

.category-button {
  padding: 6px 14px;
  border-radius: 16px;
  border: 1px solid var(--color-border);
  background: var(--color-background-hover);
  color: var(--color-text);
  font-size: 13px;
  cursor: pointer;

  &.active {
    background: var(--color-primary);
    border-color: var(--color-primary);
    color: var(--color-primary-text, #fff);
  }
}

.bulk-bar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  padding: 8px 12px;
  border-radius: var(--border-radius-large);
  background-color: var(--color-primary-element-light);
}

.select-col {
  width: 44px;
  text-align: center;
}

.table-wrapper {
  overflow-x: auto;
}

.members-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 14px;

  thead {
    background: var(--color-background-hover);
    border-bottom: 2px solid var(--color-border);

    th {
      padding: 12px 10px;
      text-align: left;
      font-weight: 600;
      color: var(--color-text);
    }

    .photo-col {
      width: 40px;
      padding: 4px 6px;
    }

    /* a heading that sorts (#70): looks like the heading, not like a button */
    .sort-header {
      all: unset;
      cursor: pointer;
      white-space: nowrap;

      &:focus-visible {
        outline: 2px solid var(--color-primary-element);
        outline-offset: 2px;
      }
    }
  }

  tbody {
    td.photo-col {
      padding: 4px 6px;
    }

    .photo-thumb {
      display: block;
      width: 32px;
      height: 32px;
      border-radius: 50%;
      object-fit: cover;
    }

    tr {
      border-bottom: 1px solid var(--color-border);
      transition: background 0.2s;

      /* the row color is a variable so the sticky actions cell can paint exactly the same (App.vue) */
      &:hover {
        --row-tint: var(--color-background-hover);
      }

      &.editing {
        --row-tint: var(--color-primary-light);
      }

      td {
        padding: 12px 10px;
        color: var(--color-text);
      }
    }
  }
}

.long-text-cell {
  max-width: 260px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.office { color: var(--color-text-maxcontrast); margin-left: 6px; white-space: nowrap; }

.role-badge {
  display: inline-block;
  padding: 4px 8px;
  border-radius: 12px;
  font-size: 12px;
  font-weight: 600;
  text-transform: uppercase;

  &.member {
    background: var(--color-primary-light);
    color: var(--color-primary);
  }

  &.admin {
    background: var(--color-error-light);
    color: var(--color-error);
  }

  &.treasurer {
    background: var(--color-success-light);
    color: var(--color-success);
  }
}

.status-cell {
  display: flex;
  align-items: center;
  gap: 6px;
}

.status-badge {
  display: inline-block;
  padding: 4px 8px;
  border-radius: 12px;
  font-size: 12px;
  font-weight: 600;

  &.former {
    background: var(--color-warning-light);
    color: var(--color-warning);
  }

  &.deceased {
    background: var(--color-background-darker);
    color: var(--color-text-secondary);
  }

  &.deactivated {
    background: var(--color-background-darker);
    color: var(--color-text-maxcontrast);
  }

  &.anonymized {
    background: var(--color-background-darker);
    color: var(--color-text-maxcontrast);
    font-style: italic;
  }

  &.honorary {
    background: var(--color-background-darker);
    color: var(--color-main-text);
  }

  &.founding {
    background: none;
    padding: 0;
    color: var(--color-warning);
    font-size: 14px;
  }
}

.actions {
  display: flex;
  gap: 4px;
  align-items: center;
}

.empty-state {
  text-align: center;
  color: var(--color-text-secondary);
  padding: 40px 20px;
}
.photo-field {
  grid-column: 1 / -1;
  display: flex;
  gap: 16px;
  align-items: flex-start;
  margin: 8px 0;

  .photo-preview {
    width: 128px;
    height: 128px;
    border-radius: var(--border-radius-large);
    object-fit: cover;
    flex-shrink: 0;
  }

  .photo-controls {
    display: flex;
    flex-direction: column;
    gap: 6px;
  }

  .photo-buttons {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
  }
}
</style>
