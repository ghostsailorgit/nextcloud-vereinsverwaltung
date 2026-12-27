/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import test from 'node:test'
import assert from 'node:assert/strict'
import { feeTotals } from '../../js/feeTotals.js'

test('canceled fees are neither outstanding nor paid', () => {
  const fees = [
    { status: 'open', amount: 10 },
    { status: 'overdue', amount: 20 },
    { status: 'collecting', amount: 40 },
    { status: 'paid', amount: 80 },
    { status: 'cancelled', amount: 160 },
  ]
  assert.deepEqual(feeTotals(fees), { outstanding: 70, paid: 80 })
  assert.deepEqual(feeTotals([]), { outstanding: 0, paid: 0 })
})
