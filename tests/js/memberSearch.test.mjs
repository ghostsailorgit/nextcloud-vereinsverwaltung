/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import test from 'node:test'
import assert from 'node:assert/strict'
import { matchesMemberSearch } from '../../js/memberSearch.js'

const member = { id: 7, firstName: 'Änne', name: 'Großmuster', phone: '0123 / 456 78', city: 'Musterstadt', custom: { 3: 'Trompete' } }

test('every word has to occur, in any order, without accents or case', () => {
  assert.ok(matchesMemberSearch(member, 'grossmuster anne'))
  assert.ok(matchesMemberSearch(member, 'trompete MUSTERSTADT'))
  assert.ok(!matchesMemberSearch(member, 'anne posaune'))
})

test('a phone number matches without blanks and slashes, and nothing typed matches everybody', () => {
  assert.ok(matchesMemberSearch(member, '012345678'))
  assert.ok(matchesMemberSearch(member, '  '))
})
