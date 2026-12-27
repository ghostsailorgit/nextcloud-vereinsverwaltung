<!--
  - SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
  <!-- One change for the selected members (#75): choose, preview what happens member by member, then apply. -->
  <NcDialog
    :open="!!action"
    :name="title"
    size="normal"
    @update:open="(v) => { if (!v) close() }"
  >
    <!-- NcDialog ignores Escape while an input has the focus; an open list takes the first Escape itself -->
    <div v-if="action" class="bulk-dialog" @keydown.esc="(e) => { if (!e.target.closest('[aria-expanded=true]')) close() }">
      <p>{{ n('verein', '%n member selected', '%n members selected', memberIds.length) }}</p>

      <template v-if="action === 'field'">
        <NcSelect
          v-model="fieldId"
          :options="fields"
          :reduce="f => f.id"
          label="label"
          :input-label="t('verein', 'Own field')"
          :placeholder="t('verein', 'Choose a field')"
        />
        <template v-if="field">
          <NcCheckboxRadioSwitch v-if="field.type === 'checkbox'" v-model="checked">
            {{ field.label }}
          </NcCheckboxRadioSwitch>
          <NcSelect
            v-else-if="field.type === 'select' || field.type === 'multiselect'"
            v-model="choice"
            :options="field.options || []"
            :multiple="field.type === 'multiselect'"
            :input-label="field.type === 'multiselect' ? t('verein', 'Values') : t('verein', 'New value')"
            :placeholder="field.type === 'multiselect' && mode !== 'set' ? t('verein', 'Select…') : t('verein', 'Empty (remove the value)')"
          />
          <div v-else-if="field.type === 'date'" class="form-group">
            <label :for="'bulk-date-' + field.id">{{ t('verein', 'New value') }}</label>
            <input :id="'bulk-date-' + field.id" v-model="text" type="date" class="form-input" />
          </div>
          <NcTextArea
            v-else-if="field.type === 'longtext'"
            :model-value="text"
            :label="t('verein', 'New value')"
            :placeholder="t('verein', 'Empty (remove the value)')"
            :maxlength="MAX_LONG_TEXT"
            resize="vertical"
            rows="4"
            @update:model-value="text = $event"
          />
          <NcTextField
            v-else
            :model-value="text"
            :label="t('verein', 'New value')"
            :placeholder="t('verein', 'Empty (remove the value)')"
            @update:model-value="text = $event"
          />
          <!-- "set" replaces all choices a member has, so adding is the default (#83) -->
          <fieldset v-if="field.type === 'multiselect'" class="bulk-mode">
            <legend class="hidden-visually">{{ t('verein', 'What to do with the chosen values') }}</legend>
            <NcCheckboxRadioSwitch v-model="mode" type="radio" name="bulk-mode" value="add">{{ t('verein', 'Add, keep the other values') }}</NcCheckboxRadioSwitch>
            <NcCheckboxRadioSwitch v-model="mode" type="radio" name="bulk-mode" value="remove">{{ t('verein', 'Remove, keep the other values') }}</NcCheckboxRadioSwitch>
            <NcCheckboxRadioSwitch v-model="mode" type="radio" name="bulk-mode" value="set">{{ t('verein', 'Replace all values') }}</NcCheckboxRadioSwitch>
          </fieldset>
          <NcCheckboxRadioSwitch v-if="field.type !== 'multiselect' || mode === 'set'" v-model="onlyEmpty">
            {{ t('verein', 'Only where the field is not filled in yet') }}
          </NcCheckboxRadioSwitch>
        </template>
      </template>

      <template v-if="action === 'group'">
        <NcSelect
          v-model="groupId"
          :options="groups"
          :reduce="g => g.id"
          label="name"
          :input-label="t('verein', 'Group')"
          :placeholder="t('verein', 'Choose a group')"
        />
        <div class="form-group">
          <label for="bulk-joined-on">{{ t('verein', 'In the group since') }}</label>
          <input id="bulk-joined-on" v-model="joinedOn" type="date" class="form-input" />
        </div>
      </template>

      <template v-if="action === 'feeRate'">
        <NcSelect
          v-model="feeRateId"
          :options="feeRates"
          :reduce="r => r.id"
          label="label"
          :input-label="t('verein', 'Fee category')"
          :placeholder="t('verein', 'Default category of the club')"
        />
      </template>

      <div v-if="preview" class="bulk-preview">
        <p>
          <strong>{{ n('verein', '%n will be changed', '%n will be changed', preview.changed) }}</strong>,
          {{ n('verein', '%n stays as it is', '%n stay as they are', preview.unchanged) }},
          {{ n('verein', '%n cannot be changed', '%n cannot be changed', preview.skipped) }}
        </p>
        <ul v-if="notes.length" class="bulk-notes">
          <li v-for="item in notes" :key="item.memberId">
            {{ item.name || ('#' + item.memberId) }}: {{ item.reason }}
          </li>
        </ul>
        <p v-if="hiddenNotes > 0" class="hint">{{ n('verein', 'and %n more', 'and %n more', hiddenNotes) }}</p>
      </div>
    </div>
    <template #actions>
      <NcButton variant="tertiary" :disabled="busy" @click="close">{{ t('verein', 'Cancel') }}</NcButton>
      <NcButton v-if="!preview" variant="secondary" :disabled="!ready || busy" @click="run(false)">
        {{ t('verein', 'Preview') }}
      </NcButton>
      <NcButton v-else variant="primary" :disabled="busy || preview.changed === 0" @click="run(true)">
        {{ n('verein', 'Change %n member', 'Change %n members', preview.changed) }}
      </NcButton>
    </template>
  </NcDialog>
</template>

<script>
import { ref, computed, watch } from 'vue'
import { showSuccess, showError } from '@nextcloud/dialogs'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import { t, n } from '@nextcloud/l10n'
import { api } from '../api'
import { extractErrorMessage } from '../errorMessage'
import { MAX_LONG_TEXT } from '../customFields'

const MAX_NOTES = 20

const today = () => {
  const d = new Date()
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

export default {
  name: 'BulkDialog',
  components: { NcDialog, NcButton, NcSelect, NcTextArea, NcTextField, NcCheckboxRadioSwitch },
  props: {
    // 'field' | 'group' | 'feeRate'; null = closed
    action: { type: String, default: null },
    memberIds: { type: Array, default: () => [] },
    // own fields the user may change
    fields: { type: Array, default: () => [] },
    groups: { type: Array, default: () => [] },
    // { id, label }
    feeRates: { type: Array, default: () => [] },
  },
  emits: ['close', 'done'],
  setup(props, { emit }) {
    const busy = ref(false)
    const preview = ref(null)
    const fieldId = ref(null)
    const text = ref('')
    const choice = ref(null)
    const checked = ref(true)
    const mode = ref('add')
    const onlyEmpty = ref(false)
    const groupId = ref(null)
    const joinedOn = ref(today())
    const feeRateId = ref(null)

    const field = computed(() => props.fields.find(f => f.id === fieldId.value) || null)
    const title = computed(() => ({
      field: t('verein', 'Set an own field'),
      group: t('verein', 'Add to a group'),
      feeRate: t('verein', 'Set the fee category'),
    })[props.action] || '')
    const ready = computed(() => {
      if (props.action === 'field') {
        return !!field.value && (field.value.type !== 'multiselect' || mode.value === 'set' || (choice.value || []).length > 0)
      }
      if (props.action === 'group') return !!groupId.value && !!joinedOn.value
      return props.action === 'feeRate'
    })

    const reset = () => {
      preview.value = null
      fieldId.value = null
      text.value = ''
      choice.value = null
      checked.value = true
      mode.value = 'add'
      onlyEmpty.value = false
      groupId.value = null
      joinedOn.value = today()
      feeRateId.value = null
    }
    watch(() => props.action, reset)
    // any change of the choice makes the preview outdated
    watch([fieldId, text, choice, checked, mode, onlyEmpty, groupId, joinedOn, feeRateId], () => { preview.value = null })
    watch(fieldId, () => {
      text.value = ''
      choice.value = field.value?.type === 'multiselect' ? [] : null
      checked.value = true
    })

    const fieldMode = computed(() => (field.value?.type === 'multiselect' ? mode.value : 'set'))
    const value = () => {
      const f = field.value
      if (!f) return ''
      if (f.type === 'checkbox') return checked.value ? '1' : ''
      if (f.type === 'multiselect') return JSON.stringify(choice.value || [])
      if (f.type === 'select') return choice.value || ''
      return text.value || ''
    }

    const notes = computed(() => (preview.value?.items || []).filter(i => i.reason).slice(0, MAX_NOTES))
    const hiddenNotes = computed(() => Math.max(0, (preview.value?.items || []).filter(i => i.reason).length - MAX_NOTES))

    const close = () => {
      if (!busy.value) emit('close')
    }

    const run = async (apply) => {
      busy.value = true
      try {
        const payload = { action: props.action, memberIds: JSON.stringify(props.memberIds), apply: apply ? 1 : 0 }
        if (props.action === 'field') Object.assign(payload, { fieldId: fieldId.value, value: value(), mode: fieldMode.value, onlyEmpty: onlyEmpty.value && fieldMode.value === 'set' ? 1 : 0 })
        if (props.action === 'group') Object.assign(payload, { groupId: groupId.value, joinedOn: joinedOn.value })
        if (props.action === 'feeRate') payload.feeRateId = feeRateId.value || ''
        const result = (await api.post('members/bulk', payload)).data.data
        if (!apply) {
          preview.value = result
          return
        }
        showSuccess(n('verein', '%n member changed', '%n members changed', result.changed))
        emit('done')
      } catch (error) {
        showError(extractErrorMessage(error, t('verein', 'The change could not be made')))
      } finally {
        busy.value = false
      }
    }

    return { t, n, MAX_LONG_TEXT, busy, preview, fieldId, field, text, choice, checked, mode, onlyEmpty, groupId, joinedOn, feeRateId, title, ready, notes, hiddenNotes, close, run }
  },
}
</script>

<style scoped>
.bulk-dialog {
  display: flex;
  flex-direction: column;
  gap: 12px;
  padding-bottom: 8px;
}
.bulk-mode { margin: 0; padding: 0; border: 0; }
.bulk-notes {
  margin: 0;
  padding-left: 20px;
  list-style: disc;
  max-height: 200px;
  overflow-y: auto;
}
</style>
