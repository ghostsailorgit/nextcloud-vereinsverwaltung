/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import test from 'node:test'
import assert from 'node:assert/strict'
import { sendInBatches } from '../../js/batches.js'

const people = Array.from({ length: 45 }, (_, i) => i + 1)
const failingAt = (call, error) => {
  let n = 0
  return async (part) => {
    if (++n === call) throw error
    return part.length
  }
}

test('everybody once, in order, at most 20 at a time', async () => {
  const parts = []
  const { results, rest, error } = await sendInBatches(people, async (part) => { parts.push(part); return part.length })
  assert.deepEqual(results, [20, 20, 5])
  assert.deepEqual(parts.flat(), people)
  assert.deepEqual(rest, [])
  assert.equal(error, null)
})

test('after a timeout the confirmed ones are not sent again and the part under way is unsure', async () => {
  const timeout = { response: { status: 504 } }
  const { results, rest, unsure, error } = await sendInBatches(people, failingAt(2, timeout))
  assert.deepEqual(results, [20])
  assert.deepEqual(rest, people.slice(20))
  assert.equal(unsure, 20)
  assert.equal(error, timeout)
})

test('without an answer the last, smaller part is unsure', async () => {
  const { rest, unsure } = await sendInBatches(people, failingAt(3, new Error('Network Error')))
  assert.equal(rest.length, 5)
  assert.equal(unsure, 5)
})

test('a refused request sent nothing', async () => {
  const { results, rest, unsure } = await sendInBatches(people, failingAt(1, { response: { status: 429 } }))
  assert.deepEqual(results, [])
  assert.deepEqual(rest, people)
  assert.equal(unsure, 0)
})
