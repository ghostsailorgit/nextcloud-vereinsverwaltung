<!--
  - SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
  <div class="groups-page">
    <div class="card">
      <div class="section-header">
        <h2>{{ t('verein', 'Groups') }}</h2>
        <NcButton v-if="canDefine && !showForm" variant="primary" @click="startAdd">{{ t('verein', 'Add group') }}</NcButton>
      </div>
      <p class="hint">{{ t('verein', 'Groups inside the club, e.g. training groups. A member can be in none, one or several. Joining and leaving are recorded for each stay, also when somebody joins again.') }}</p>

      <form v-if="showForm" class="group-form" @submit.prevent="saveGroup">
        <NcTextField :model-value="form.name" @update:model-value="form.name = $event" :label="t('verein', 'Name')" maxlength="100" required />
        <NcTextField :model-value="form.description" @update:model-value="form.description = $event" :label="t('verein', 'Description (optional)')" maxlength="255" />
        <template v-if="canLinkFee">
          <NcSelect
            v-model="form.feeRate"
            :options="feeRateOptions"
            :input-label="t('verein', 'Fee of the group (optional)')"
            :placeholder="t('verein', 'Select…')"
            label="label"
          />
          <p class="hint group-fee-hint">{{ t('verein', 'Members of the group pay this fee category in addition to their own. An admission fee of this category is not charged.') }}</p>
        </template>
        <div class="buttons">
          <NcButton type="submit" variant="primary" :disabled="busy">{{ form.id ? t('verein', 'Save') : t('verein', 'Add') }}</NcButton>
          <NcButton type="button" variant="tertiary" @click="showForm = false">{{ t('verein', 'Cancel') }}</NcButton>
        </div>
      </form>

      <form v-if="connecting.group" class="group-form" @submit.prevent="connect">
        <NcSelect
          v-model="connecting.choice"
          class="nextcloud-choice"
          :options="connecting.options"
          :input-label="t('verein', 'Nextcloud group for “{name}”', { name: connecting.group.name })"
          :placeholder="t('verein', 'Select…')"
          label="label"
          :clearable="false"
          @search="searchNextcloudGroups"
        />
        <p class="hint group-fee-hint">{{ t('verein', 'Current members with a linked Nextcloud account are added to the Nextcloud group and get access to everything shared with it. They are removed when they leave. People added in Nextcloud by hand stay. Whoever may manage the members of this group then decides who gets in.') }}</p>
        <div class="buttons">
          <NcButton type="submit" variant="primary" :disabled="busy || !connecting.choice">{{ t('verein', 'Connect') }}</NcButton>
          <NcButton type="button" variant="tertiary" @click="connecting.group = null">{{ t('verein', 'Cancel') }}</NcButton>
        </div>
      </form>

      <div v-if="groups.length" class="table-scroll">
        <table>
          <thead><tr><th>{{ t('verein', 'Group') }}</th><th>{{ t('verein', 'Description') }}</th><th v-if="canLinkFee">{{ t('verein', 'Fee category') }}</th><th v-if="showNextcloud">{{ t('verein', 'Nextcloud group') }}</th><th class="num">{{ t('verein', 'Current members') }}</th><th>{{ t('verein', 'Actions') }}</th></tr></thead>
          <tbody>
            <tr v-for="g in groups" :key="g.id" :class="{ selected: selected && selected.id === g.id }">
              <td>{{ g.name }}</td>
              <td>{{ g.description || '–' }}</td>
              <td v-if="canLinkFee">{{ feeRateName(g.feeRateId) }}</td>
              <td v-if="showNextcloud">{{ g.ncGroupName || '–' }}</td>
              <td class="num">{{ g.currentMembers }}</td>
              <td>
                <div class="row-actions">
                  <NcButton variant="secondary" @click="open(g)">{{ t('verein', 'Open') }}</NcButton>
                  <NcActions v-if="canDefine || canLinkFee" force-menu :aria-label="t('verein', 'More actions for {name}', { name: g.name })">
                    <NcActionButton v-if="canDefine" close-after-click @click="startEdit(g)">{{ t('verein', 'Edit') }}</NcActionButton>
                    <NcActionButton v-if="canLinkFee && !g.ncGroup" close-after-click @click="startConnect(g)">{{ t('verein', 'Connect Nextcloud group') }}</NcActionButton>
                    <NcActionButton v-if="canLinkFee && g.ncGroup" close-after-click @click="disconnect(g)">{{ t('verein', 'Disconnect Nextcloud group') }}</NcActionButton>
                    <NcActionButton v-if="canDefine" close-after-click @click="removeGroup(g)">{{ t('verein', 'Delete') }}</NcActionButton>
                  </NcActions>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <p v-else-if="loaded" class="hint">{{ t('verein', 'No group yet.') }}</p>
    </div>

    <div v-if="selected" class="card">
      <h3>{{ selected.name }}</h3>

      <form v-if="canManage" class="add-member" @submit.prevent="addMembers">
        <NcSelect
          v-model="adding.members"
          :options="memberOptions"
          :input-label="t('verein', 'Add members')"
          :placeholder="t('verein', 'Select…')"
          label="label"
          multiple
          :close-on-select="false"
        />
        <label class="date-field">
          <span>{{ t('verein', 'Date joined') }}</span>
          <input v-model="adding.joinedOn" type="date" class="form-input" required />
        </label>
        <NcButton type="submit" variant="primary" :disabled="busy || !adding.members.length">{{ t('verein', 'Add') }}</NcButton>
      </form>

      <h4>{{ t('verein', 'Current members ({count})', { count: current.length }) }}</h4>
      <p v-if="selected.ncGroup && withoutAccount" class="hint">{{ n('verein', '%n member has no linked Nextcloud account and is not in the Nextcloud group.', '%n members have no linked Nextcloud account and are not in the Nextcloud group.', withoutAccount) }}</p>
      <div v-if="current.length" class="table-scroll">
        <table>
          <thead><tr><th>{{ t('verein', 'Member') }}</th><th>{{ t('verein', 'Date joined') }}</th><th v-if="showCurrentEnd">{{ t('verein', 'Date left') }}</th><th v-if="canLinkFee">{{ t('verein', 'Fee category') }}</th><th v-if="canManage">{{ t('verein', 'Actions') }}</th></tr></thead>
          <tbody>
            <tr v-for="p in current" :key="p.id">
              <td>{{ p.memberName }}</td>
              <template v-if="editing.id === p.id">
                <td><input v-model="editing.joinedOn" type="date" class="form-input" required /></td>
                <td><input v-model="editing.leftOn" type="date" class="form-input" /></td>
                <td v-if="canLinkFee" class="fee-cell">
                  <NcSelect v-model="editing.feeRate" :options="feeRateOptions" label="label" :aria-label-combobox="t('verein', 'Fee category')" :placeholder="t('verein', 'as the group')" />
                </td>
                <td><div class="row-actions"><NcButton variant="primary" :disabled="busy" @click="savePeriod">{{ t('verein', 'Save') }}</NcButton><NcButton variant="tertiary" @click="editing.id = null">{{ t('verein', 'Cancel') }}</NcButton></div></td>
              </template>
              <template v-else>
                <td>{{ formatDate(p.joinedOn) }}</td>
                <td v-if="showCurrentEnd">{{ p.leftOn ? formatDate(p.leftOn) : '–' }}</td>
                <td v-if="canLinkFee">{{ p.feeRateId ? feeRateName(p.feeRateId) : t('verein', 'as the group') }}</td>
                <td v-if="canManage">
                  <div class="row-actions">
                    <NcButton variant="secondary" @click="startEnd(p)">{{ t('verein', 'End') }}</NcButton>
                    <NcActions force-menu :aria-label="t('verein', 'More actions for {name}', { name: p.memberName })">
                      <NcActionButton close-after-click @click="startEditPeriod(p)">{{ t('verein', 'Edit') }}</NcActionButton>
                      <NcActionButton close-after-click @click="removePeriod(p)">{{ t('verein', 'Delete') }}</NcActionButton>
                    </NcActions>
                  </div>
                </td>
              </template>
            </tr>
          </tbody>
        </table>
      </div>
      <p v-else class="hint">{{ t('verein', 'Nobody is in this group at the moment.') }}</p>

      <h4>{{ t('verein', 'Earlier periods ({count})', { count: earlier.length }) }}</h4>
      <div v-if="earlier.length" class="table-scroll">
        <table>
          <thead><tr><th>{{ t('verein', 'Member') }}</th><th>{{ t('verein', 'Date joined') }}</th><th>{{ t('verein', 'Date left') }}</th><th v-if="canManage">{{ t('verein', 'Actions') }}</th></tr></thead>
          <tbody>
            <tr v-for="p in earlier" :key="p.id">
              <td>{{ p.memberName }} <span v-if="p.memberFormer" class="hint">({{ t('verein', 'left the club') }})</span></td>
              <template v-if="editing.id === p.id">
                <td><input v-model="editing.joinedOn" type="date" class="form-input" required /></td>
                <td><input v-model="editing.leftOn" type="date" class="form-input" /></td>
                <td><div class="row-actions"><NcButton variant="primary" :disabled="busy" @click="savePeriod">{{ t('verein', 'Save') }}</NcButton><NcButton variant="tertiary" @click="editing.id = null">{{ t('verein', 'Cancel') }}</NcButton></div></td>
              </template>
              <template v-else>
                <td>{{ formatDate(p.joinedOn) }}</td>
                <td>{{ p.leftOn ? formatDate(p.leftOn) : '–' }}</td>
                <td v-if="canManage">
                  <NcActions force-menu :aria-label="t('verein', 'More actions for {name}', { name: p.memberName })">
                    <NcActionButton close-after-click @click="startEditPeriod(p)">{{ t('verein', 'Edit') }}</NcActionButton>
                    <NcActionButton close-after-click @click="removePeriod(p)">{{ t('verein', 'Delete') }}</NcActionButton>
                  </NcActions>
                </td>
              </template>
            </tr>
          </tbody>
        </table>
      </div>
      <p v-else class="hint">{{ t('verein', 'No earlier periods.') }}</p>
    </div>
  </div>
</template>

<script>
import { ref, reactive, computed, onMounted } from 'vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { t, n } from '@nextcloud/l10n'
import { api } from '../api'
import { can, currentClub } from '../store/club'
import { confirmAction } from '../confirm'
import { extractErrorMessage } from '../errorMessage'
import { formatDate } from '../format'

const today = () => {
  const d = new Date()
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

export default {
  name: 'Groups',
  components: { NcActionButton, NcActions, NcButton, NcSelect, NcTextField },
  setup() {
    const canManage = computed(() => can('verein.member.manage'))
    // defining groups needs the permission for the whole club, not one limited to some groups (department heads)
    const canDefine = computed(() => canManage.value && !Array.isArray(currentClub.value?.memberScope?.manage))
    // what members are charged is up to those who manage the fee categories
    const canLinkFee = computed(() => can('verein.club.manage'))
    const feeRates = computed(() => currentClub.value?.feeRates || [])
    const feeRateOptions = computed(() => feeRates.value.filter(r => !r.isDefault).map(r => ({ id: r.id, label: r.name })))
    const feeRateName = (id) => feeRates.value.find(r => r.id === id)?.name || '–'
    const groups = ref([])
    const loaded = ref(false)
    const busy = ref(false)
    const showForm = ref(false)
    const form = reactive({ id: null, name: '', description: '', feeRate: null })
    const selected = ref(null)
    const periods = ref([])
    const members = ref([])
    const adding = reactive({ members: [], joinedOn: today() })
    const editing = reactive({ id: null, joinedOn: '', leftOn: '', feeRate: null })

    // an open period of somebody who left the club belongs to the past, even without a date left
    // the last day still counts, as in ClubGroupMember::isCurrent()
    const isCurrent = (p) => (!p.leftOn || p.leftOn >= today()) && !p.memberFormer
    const current = computed(() => periods.value.filter(isCurrent))
    const withoutAccount = computed(() => current.value.filter(p => !p.hasAccount).length)
    const showNextcloud = computed(() => groups.value.some(g => g.ncGroup))
    const connecting = reactive({ group: null, choice: null, options: [] })
    const earlier = computed(() => periods.value.filter(p => !isCurrent(p)))
    const showCurrentEnd = computed(() => current.value.some(p => p.leftOn || p.id === editing.id))

    const memberOptions = computed(() => {
      const inGroup = new Set(current.value.filter(p => !p.leftOn).map(p => p.memberId))
      return members.value
        .filter(m => !m.isFormer && !inGroup.has(m.id))
        .map(m => ({ id: m.id, label: m.fullName }))
        .sort((a, b) => a.label.localeCompare(b.label))
    })

    const call = async (action) => {
      busy.value = true
      try {
        await action()
        return true
      } catch (error) {
        showError(extractErrorMessage(error, t('verein', 'Action failed')))
        return false
      } finally {
        busy.value = false
      }
    }

    const loadGroups = async () => {
      const res = await api.get('groups')
      groups.value = res.data.data
      loaded.value = true
    }
    const loadPeriods = async () => {
      const res = await api.get(`groups/${selected.value.id}/members`)
      periods.value = res.data.data
    }

    const open = (group) => call(async () => {
      selected.value = group
      editing.id = null
      await loadPeriods()
    })

    const startAdd = () => {
      Object.assign(form, { id: null, name: '', description: '', feeRate: null })
      showForm.value = true
    }
    const startEdit = (group) => {
      Object.assign(form, { id: group.id, name: group.name, description: group.description || '', feeRate: feeRateOptions.value.find(o => o.id === group.feeRateId) || null })
      showForm.value = true
    }
    const saveGroup = () => call(async () => {
      const payload = { name: form.name, description: form.description }
      if (canLinkFee.value) payload.feeRateId = form.feeRate?.id ?? ''
      if (form.id) await api.put(`groups/${form.id}`, payload)
      else await api.post('groups', payload)
      showForm.value = false
      await loadGroups()
      if (selected.value && selected.value.id === form.id) selected.value = groups.value.find(g => g.id === form.id) || null
    })
    const searchNextcloudGroups = async (search = '') => {
      const group = connecting.group
      const found = (await api.get('groups/nextcloud', { params: { search } })).data.data
      if (connecting.group !== group) return
      connecting.options = [{ id: null, label: t('verein', 'Create a new Nextcloud group') }, ...found]
    }
    const startConnect = (group) => call(async () => {
      Object.assign(connecting, { group, choice: null, options: [] })
      await searchNextcloudGroups()
      connecting.choice = connecting.options[0]
    })
    const setConnection = async (group, payload) => {
      await api.put(`groups/${group.id}/nextcloud`, payload)
      await loadGroups()
      if (selected.value) selected.value = groups.value.find(g => g.id === selected.value.id) || null
    }
    const connect = () => call(async () => {
      await setConnection(connecting.group, connecting.choice.id === null ? { create: 1 } : { ncGroup: connecting.choice.id })
      connecting.group = null
      showSuccess(t('verein', 'Nextcloud group connected'))
    })
    const disconnect = async (group) => {
      if (!(await confirmAction(t('verein', 'Disconnect Nextcloud group'), t('verein', 'Everyone added automatically is removed from “{name}” and loses access to what is shared with it. The Nextcloud group itself stays. Only its group administrator or a Nextcloud administrator can connect it again.', { name: group.ncGroupName }), { labelConfirm: t('verein', 'Disconnect'), severity: 'error' }))) return
      await call(() => setConnection(group, { ncGroup: '' }))
    }
    const removeGroup = async (group) => {
      if (!(await confirmAction(t('verein', 'Delete group'), t('verein', 'Delete “{name}” with all recorded periods of its members?', { name: group.name })
        + (group.ncGroup ? ' ' + t('verein', 'Everyone added automatically is removed from the Nextcloud group “{name}” and loses access to what is shared with it.', { name: group.ncGroupName }) : ''), { labelConfirm: t('verein', 'Delete'), severity: 'error' }))) return
      await call(async () => {
        await api.delete(`groups/${group.id}`)
        if (selected.value && selected.value.id === group.id) selected.value = null
        await loadGroups()
      })
    }

    const refresh = async () => {
      await Promise.all([loadPeriods(), loadGroups()])
    }

    const addMembers = async () => {
      const list = [...adding.members]
      const done = await call(async () => {
        for (const member of list) {
          await api.post(`groups/${selected.value.id}/members`, { memberId: member.id, joinedOn: adding.joinedOn })
          adding.members = adding.members.filter(m => m.id !== member.id)
        }
      })
      await call(refresh)
      if (done) showSuccess(n('verein', '%n member added', '%n members added', list.length))
    }

    const ownRate = (p) => feeRateOptions.value.find(o => o.id === p.feeRateId) || null
    const startEditPeriod = (p) => Object.assign(editing, { id: p.id, joinedOn: p.joinedOn, leftOn: p.leftOn || '', feeRate: ownRate(p) })
    const startEnd = (p) => Object.assign(editing, { id: p.id, joinedOn: p.joinedOn, leftOn: today(), feeRate: ownRate(p) })
    const savePeriod = () => call(async () => {
      const payload = { joinedOn: editing.joinedOn, leftOn: editing.leftOn }
      if (canLinkFee.value) payload.feeRateId = editing.feeRate?.id ?? ''
      await api.put(`group-members/${editing.id}`, payload)
      editing.id = null
      await refresh()
    })
    const removePeriod = async (p) => {
      if (!(await confirmAction(t('verein', 'Delete period'), t('verein', 'Delete this period of {name}? Use this only for entries made by mistake.', { name: p.memberName }), { labelConfirm: t('verein', 'Delete'), severity: 'error' }))) return
      await call(async () => {
        await api.delete(`group-members/${p.id}`)
        await refresh()
      })
    }

    onMounted(async () => {
      await call(loadGroups)
      if (canManage.value) {
        await call(async () => {
          members.value = (await api.getMembers()).data.members
        })
      }
    })

    return {
      t, n, connecting, withoutAccount, showNextcloud, startConnect, searchNextcloudGroups, connect, disconnect, formatDate, canManage, canDefine, canLinkFee, feeRateOptions, feeRateName, groups, loaded, busy, showForm, form, selected, adding, editing, current, earlier, showCurrentEnd, memberOptions,
      open, startAdd, startEdit, saveGroup, removeGroup, addMembers, startEditPeriod, startEnd, savePeriod, removePeriod,
    }
  },
}
</script>

<style scoped>
.card {
  background: var(--color-main-background);
  border: 1px solid var(--color-border);
  border-radius: 12px;
  padding: 20px 24px;
  margin-bottom: 20px;
}
.section-header { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
.hint { color: var(--color-text-maxcontrast); }
.nextcloud-choice { grid-column: 1 / -1; max-width: 480px; }
.group-fee-hint { grid-column: 1 / -1; margin: 0; }
.fee-cell { min-width: 200px; }
.group-form { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; margin: 12px 0; align-items: end; }
.buttons { grid-column: 1 / -1; display: flex; gap: 8px; }
.add-member { display: grid; grid-template-columns: minmax(220px, 2fr) minmax(160px, 1fr) auto; gap: 12px; align-items: end; margin-bottom: 12px; }
.date-field { display: flex; flex-direction: column; gap: 4px; }
table { width: 100%; border-collapse: collapse; }
th, td { text-align: left; padding: 6px 8px; border-bottom: 1px solid var(--color-border); }
.num { text-align: right; }
tr.selected { background: var(--color-background-hover); }
.row-actions { display: flex; align-items: center; gap: 4px; }
@media (max-width: 600px) {
  .add-member { grid-template-columns: 1fr; }
}
</style>
