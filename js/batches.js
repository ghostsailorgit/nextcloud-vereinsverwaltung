/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
const BATCH = 20

// Emails in several requests, so none runs into the server's time limit. Stops at the first failure: `rest` has the items
// without a confirmed result, and for the first `unsure` of them the server may have sent the email before it broke off.
export async function sendInBatches(items, send) {
  const results = []
  for (let i = 0; i < items.length; i += BATCH) {
    const part = items.slice(i, i + BATCH)
    try {
      results.push(await send(part))
    } catch (error) {
      const refused = error.response && error.response.status < 500
      return { results, rest: items.slice(i), unsure: refused ? 0 : part.length, error }
    }
  }
  return { results, rest: [], unsure: 0, error: null }
}
