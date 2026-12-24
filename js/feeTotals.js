/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
// What members still owe and what they paid; a canceled fee is no money the club expects.
// "pending" is the name older versions used for "open" (StatisticsService).
export function feeTotals(fees) {
  const sum = (...statuses) => fees.filter(f => statuses.includes(f.status)).reduce((total, f) => total + (f.amount || 0), 0)
  return { outstanding: sum('open', 'pending', 'overdue', 'collecting'), paid: sum('paid') }
}
