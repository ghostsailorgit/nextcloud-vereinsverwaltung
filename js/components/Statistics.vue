<!--
  - SPDX-FileCopyrightText: 2025 Wacken2012 and the nextcloud-verein contributors <https://github.com/Wacken2012/nextcloud-verein>
  - SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
  - SPDX-License-Identifier: AGPL-3.0-only
-->
<template>
  <div class="statistics-container">
    <header class="section-header">
      <h1>📊 {{ t('verein', 'Dashboard') }}</h1>
      <p class="section-subtitle">{{ t('verein', 'Overview and statistics of the club') }}</p>
    </header>

    <NcNoteCard v-if="errorMessage" type="error" :heading="t('verein', 'Error loading the statistics')" :text="errorMessage" />

    <!-- Loading State -->
    <div v-if="loading" class="loading-state">
      <div class="spinner"></div>
      <p>{{ t('verein', 'Loading data…') }}</p>
    </div>

    <!-- Statistik-Widgets -->
    <div v-else class="stats-grid">
      <!-- Widget: Mitglieder -->
      <div class="stat-widget" role="button" tabindex="0" @click="emit('navigate','members')" @keydown.enter="emit('navigate','members')">
        <div class="stat-header">
          <h3 class="stat-title">{{ t('verein', 'Members') }}</h3>
          <span class="stat-icon primary">👥</span>
        </div>
        <p class="stat-value">{{ statistics.memberCount }}</p>
        <p class="stat-label">{{ t('verein', 'Active members') }}</p>
      </div>

      <!-- Widget: Offene Gebühren -->
      <div v-if="canSeeFinance" class="stat-widget is-warning" role="button" tabindex="0" @click="emit('navigate','finance')" @keydown.enter="emit('navigate','finance')">
        <div class="stat-header">
          <h3 class="stat-title">{{ t('verein', 'Unpaid fees') }}</h3>
          <span class="stat-icon warning-icon">📋</span>
        </div>
        <p class="stat-value">{{ formatCurrency(statistics.totalOpen) }}</p>
        <p class="stat-label">{{ n('verein', '%n entry', '%n entries', statistics.openCount) }}</p>
      </div>

      <!-- Widget: Bezahlte Gebühren -->
      <div v-if="canSeeFinance" class="stat-widget is-success" role="button" tabindex="0" @click="emit('navigate','finance')" @keydown.enter="emit('navigate','finance')">
        <div class="stat-header">
          <h3 class="stat-title">{{ t('verein', 'Paid fees') }}</h3>
          <span class="stat-icon success-icon">✓</span>
        </div>
        <p class="stat-value">{{ formatCurrency(statistics.totalPaid) }}</p>
        <p class="stat-label">{{ n('verein', '%n entry', '%n entries', statistics.paidCount) }}</p>
      </div>

      <!-- Widget: Fällige Gebühren -->
      <div v-if="canSeeFinance" class="stat-widget is-warning" role="button" tabindex="0" @click="emit('navigate','finance')" @keydown.enter="emit('navigate','finance')">
        <div class="stat-header">
          <h3 class="stat-title">{{ t('verein', 'Due fees') }}</h3>
          <span class="stat-icon warning-icon">📋</span>
        </div>
        <p class="stat-value">{{ formatCurrency(statistics.totalDue) }}</p>
        <p class="stat-label">{{ n('verein', '%n entry', '%n entries', statistics.dueCount) }}</p>
      </div>

      <!-- Widget: Überfällige Gebühren -->
      <div v-if="canSeeFinance" class="stat-widget is-error" role="button" tabindex="0" @click="emit('navigate','finance')" @keydown.enter="emit('navigate','finance')">
        <div class="stat-header">
          <h3 class="stat-title">{{ t('verein', 'Overdue fees') }}</h3>
          <span class="stat-icon error-icon">⚠️</span>
        </div>
        <p class="stat-value">{{ formatCurrency(statistics.totalOverdue) }}</p>
        <p class="stat-label">{{ n('verein', '%n entry', '%n entries', statistics.overdueCount) }}</p>
      </div>

      <!-- Widget: in a SEPA file, not confirmed yet -->
      <div v-if="canSeeFinance && statistics.collectingCount > 0" class="stat-widget is-warning" role="button" tabindex="0" @click="emit('navigate','finance')" @keydown.enter="emit('navigate','finance')">
        <div class="stat-header">
          <h3 class="stat-title">{{ t('verein', 'In collection') }}</h3>
          <span class="stat-icon warning-icon">🏦</span>
        </div>
        <p class="stat-value">{{ formatCurrency(statistics.totalCollecting) }}</p>
        <p class="stat-label">{{ n('verein', '%n entry', '%n entries', statistics.collectingCount) }}</p>
      </div>
    </div>

    <!-- Charts -->
    <div v-if="!loading" class="charts-grid">
      <!-- Balkendiagramm: Gebührenstatus -->
      <div v-if="canSeeFinance" class="chart-container">
        <h3 class="chart-title">💰 {{ t('verein', 'Fee status') }}</h3>
        <div class="chart-wrapper">
          <Bar
            :data="feeStatusChartData"
            :options="chartOptions.bar"
          />
        </div>
      </div>

      <!-- Liniendiagramm: Mitgliederwachstum (aus echten Beitrittsdaten) -->
      <div class="chart-container">
        <h3 class="chart-title">📈 {{ t('verein', 'Member growth (last 6 months)') }}</h3>
        <div class="chart-wrapper">
          <Line
            :data="memberGrowthChartData"
            :options="chartOptions.line"
          />
        </div>
      </div>

      <!-- Nächste Geburtstage -->
      <div class="chart-container">
        <h3 class="chart-title">🎂 {{ t('verein', 'Upcoming birthdays') }}</h3>
        <ul v-if="upcomingBirthdays.length" class="upcoming-list">
          <li v-for="entry in upcomingBirthdays" :key="entry.memberId" class="upcoming-item">
            <span class="upcoming-name">{{ entry.name }}</span>
            <span class="upcoming-detail">{{ formatDay(entry.nextDate) }} · {{ t('verein', 'turns {age}', { age: entry.turningAge }) }}</span>
          </li>
        </ul>
        <p v-else class="upcoming-empty">{{ t('verein', 'No birthdays recorded') }}</p>
      </div>

      <!-- Nächste Jubiläen -->
      <div class="chart-container">
        <h3 class="chart-title">🎉 {{ t('verein', 'Upcoming membership anniversaries') }}</h3>
        <ul v-if="upcomingAnniversaries.length" class="upcoming-list">
          <li v-for="entry in upcomingAnniversaries" :key="entry.memberId" class="upcoming-item">
            <span class="upcoming-name">{{ entry.name }}</span>
            <span class="upcoming-detail">{{ formatDay(entry.nextDate) }} · {{ n('verein', '%n year a member', '%n years a member', entry.years) }}</span>
          </li>
        </ul>
        <p v-else class="upcoming-empty">{{ t('verein', 'No membership dates recorded') }}</p>
      </div>

      <!-- Vereinskalender -->
      <div class="chart-container">
        <h3 class="chart-title">📅 {{ t('verein', 'Club calendar') }}</h3>
        <p class="subscribe-hint">
          {{ t('verein', 'Birthdays and membership anniversaries appear automatically in the read-only calendar “Club events” in the Calendar app – for the Nextcloud groups entered in the “Club” tab. There is no public link.') }}
        </p>
        <NcButton variant="secondary" @click="openCalendarApp">{{ t('verein', 'Open the Calendar app') }}</NcButton>
      </div>
    </div>
    <AssociationReport />
  </div>
</template>

<script setup lang="ts">
import { ref, onMounted, reactive } from 'vue'
import { Bar, Line } from 'vue-chartjs'
import {
  Chart as ChartJS,
  CategoryScale,
  LinearScale,
  PointElement,
  LineElement,
  BarElement,
  Filler,
  Title,
  Tooltip,
  Legend,
  Colors,
} from 'chart.js'
import api from '../api'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import AssociationReport from './AssociationReport.vue'
import { t, n } from '@nextcloud/l10n'
import { formatMoney, formatDate } from '../format'
import NcButton from '@nextcloud/vue/components/NcButton'
import { extractErrorMessage } from '../errorMessage'
import { absoluteUrl } from '../absoluteUrl'
import { can } from '../store/club'

// allow widgets to ask the parent to navigate to a different tab
const emit = defineEmits(['navigate'])

// Registriere ChartJS Komponenten
ChartJS.register(
  CategoryScale,
  LinearScale,
  PointElement,
  LineElement,
  BarElement,
  Filler,
  Title,
  Tooltip,
  Legend,
  Colors
)

interface Statistics {
  memberCount: number
  totalOpen: number
  totalPaid: number
  totalOverdue: number
  totalDue: number
  totalCollecting: number
  openCount: number
  paidCount: number
  overdueCount: number
  dueCount: number
  collectingCount: number
}

interface UpcomingBirthday {
  memberId: number
  name: string
  nextDate: string
  turningAge: number
}

interface UpcomingAnniversary {
  memberId: number
  name: string
  nextDate: string
  years: number
}

// members can be viewed without any right to the finances (e.g. a role limited to member management)
const canSeeFinance = can('verein.finance.read')

const loading = ref(true)
const errorMessage = ref('')

const statistics = reactive<Statistics>({
  memberCount: 0,
  totalOpen: 0,
  totalPaid: 0,
  totalOverdue: 0,
  totalDue: 0,
  totalCollecting: 0,
  openCount: 0,
  paidCount: 0,
  overdueCount: 0,
  dueCount: 0,
  collectingCount: 0,
})

const upcomingBirthdays = ref<UpcomingBirthday[]>([])
const upcomingAnniversaries = ref<UpcomingAnniversary[]>([])

// Chart Daten und Optionen
const feeStatusChartData = ref({
  labels: [t('verein', 'Unpaid'), t('verein', 'Paid'), t('verein', 'Overdue'), t('verein', 'In collection')],
  datasets: [
    {
      label: t('verein', 'Amount (€)'),
      data: [0, 0, 0, 0],
      backgroundColor: ['#ffd54f', '#4caf50', '#f44336', '#42a5f5'],
      borderColor: ['#fbc02d', '#388e3c', '#d32f2f', '#1976d2'],
      borderWidth: 1,
    },
  ],
})

const memberGrowthChartData = ref({
  labels: [],
  datasets: [
    {
      label: t('verein', 'Members'),
      data: [],
      borderColor: '#1976d2',
      backgroundColor: 'rgba(25, 118, 210, 0.1)',
      fill: true,
      tension: 0.3,
      pointBackgroundColor: '#1976d2',
      pointBorderColor: '#fff',
      pointBorderWidth: 2,
      pointRadius: 5,
      pointHoverRadius: 7,
    },
  ],
})

const chartOptions = reactive({
  bar: {
    responsive: true,
    maintainAspectRatio: true,
    plugins: {
      legend: {
        display: true,
        position: 'top' as const,
      },
      title: {
        display: false,
      },
    },
    scales: {
      y: {
        beginAtZero: true,
        ticks: {
          callback: function (value: unknown) {
            return formatMoney(value)
          },
        },
      },
    },
  },
  line: {
    responsive: true,
    maintainAspectRatio: true,
    plugins: {
      legend: {
        display: true,
        position: 'top' as const,
      },
      title: {
        display: false,
      },
    },
    scales: {
      y: {
        beginAtZero: true,
        ticks: {
          stepSize: 1,
        },
      },
    },
  },
})

// Funktionen
const formatCurrency = (amount: number): string => formatMoney(amount)

const formatDay = (dateString: string): string => formatDate(dateString, { day: 'numeric', month: 'long' })

const openCalendarApp = () => {
  window.location.href = absoluteUrl('/apps/calendar/')
}

const loadStatistics = async () => {
  try {
    loading.value = true
    errorMessage.value = ''

    // Lade Mitglieder-Statistiken
    const memberStatsResponse = await api.getMemberStatistics()
    if (memberStatsResponse.data.status === 'ok') {
      statistics.memberCount = memberStatsResponse.data.data.active ?? memberStatsResponse.data.data.total ?? 0
      const growth = memberStatsResponse.data.data.growthByMonth
      if (growth) {
        memberGrowthChartData.value.labels = growth.labels
        memberGrowthChartData.value.datasets[0].data = growth.data
      }
      upcomingBirthdays.value = memberStatsResponse.data.data.upcomingBirthdays || []
      upcomingAnniversaries.value = memberStatsResponse.data.data.upcomingAnniversaries || []
    }

    // Lade Gebühren-Statistiken
    const feeStatsResponse = canSeeFinance ? await api.getFeeStatistics() : null
    if (feeStatsResponse?.data.status === 'ok') {
      const feeData = feeStatsResponse.data.data

      // Aktualisiere Statistiken
      statistics.totalOpen = feeData.pendingAmount || 0
      statistics.totalPaid = feeData.paidAmount || 0
      statistics.totalOverdue = feeData.overdueAmount || 0
      statistics.totalDue = feeData.dueAmount || 0
      statistics.totalCollecting = feeData.collectingAmount || 0
      statistics.openCount = feeData.counts?.pending || 0
      statistics.paidCount = feeData.counts?.paid || 0
      statistics.overdueCount = feeData.counts?.overdue || 0
      statistics.dueCount = feeData.counts?.due || 0
      statistics.collectingCount = feeData.counts?.collecting || 0

      // Aktualisiere Chart-Daten
      feeStatusChartData.value.datasets[0].data = [
        statistics.totalOpen,
        statistics.totalPaid,
        statistics.totalOverdue,
        statistics.totalCollecting,
      ]
    }

    loading.value = false
  } catch (error) {
    loading.value = false
    errorMessage.value = extractErrorMessage(error, t('verein', 'Unknown error'))
    console.error('Statistics Error:', error)
  }
}

onMounted(() => {
  loadStatistics()
})
</script>

<style scoped lang="scss">
// Responsive Breakpoints
$breakpoint-tablet: 768px;
$breakpoint-mobile: 480px;

/* heading, a row of key figures, then the charts and lists: each over the full width. The former
   three-column grid gave the heading a whole column and squeezed the charts until they overflowed. */
.statistics-container {
  display: flex;
  flex-direction: column;
  gap: 1.5rem;
  width: 100%;
}

.section-header {
  margin: 0;

  h1 {
    margin: 0 0 0.5rem 0;
    font-size: 22px;
    font-weight: 600;
    color: var(--color-text);

    @media (max-width: $breakpoint-mobile) {
      font-size: 20px;
    }
  }

  .section-subtitle {
    margin: 0;
    font-size: 14px;
    color: var(--color-text-secondary);

    @media (max-width: $breakpoint-mobile) {
      font-size: 13px;
    }
  }
}

.loading-state {
  display: flex;
  flex-direction: column;
  justify-content: center;
  align-items: center;
  height: 300px;
  color: var(--color-text-secondary);
  font-size: 16px;
  gap: 1rem;

  .spinner {
    width: 40px;
    height: 40px;
    border: 4px solid var(--color-border);
    border-top-color: var(--color-primary);
    border-radius: 50%;
    animation: spin 0.8s linear infinite;
  }

  p {
    margin: 0;
  }
}

@keyframes spin {
  to {
    transform: rotate(360deg);
  }
}

/* Statistik-Widgets */
.stats-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
  gap: 16px;
  width: 100%;
}

.stat-widget {
  background: var(--color-main-background);
  border: 1px solid var(--color-border);
  border-radius: 12px;
  padding: 24px;
  box-shadow: 0 2px 8px var(--color-box-shadow, rgba(0, 0, 0, 0.1));
  transition: all 0.2s ease;
  display: flex;
  flex-direction: column;
  cursor: pointer;

  @media (max-width: $breakpoint-tablet) {
    padding: 16px;
  }

  @media (max-width: $breakpoint-mobile) {
    padding: 14px;
  }

  &:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    border-color: var(--color-primary);
  }

  /* not .warning/.success/.error: those are global Nextcloud classes (yellow background, other padding) */
  &.is-success {
    border-left: 4px solid var(--color-success, #4caf50);
  }

  &.is-warning {
    border-left: 4px solid var(--color-warning, #ffc107);
  }

  &.is-error {
    border-left: 4px solid var(--color-error, #f44336);
  }
}

.stat-header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 12px;
  margin-bottom: 12px;
}

.stat-title {
  margin: 0;
  font-size: 13px;
  font-weight: 600;
  color: var(--color-text-secondary);
  flex: 1;

  @media (max-width: $breakpoint-mobile) {
    font-size: 12px;
  }
}

.stat-icon {
  font-size: 20px;
  flex-shrink: 0;

  @media (max-width: $breakpoint-mobile) {
    font-size: 18px;
  }

  &.primary {
    filter: hue-rotate(0deg);
  }

  &.warning-icon {
    filter: hue-rotate(30deg);
  }

  &.success-icon {
    filter: hue-rotate(90deg);
  }

  &.error-icon {
    filter: hue-rotate(-10deg);
  }
}

.stat-value {
  margin: 0 0 8px 0;
  font-size: 24px;
  font-weight: 700;
  color: var(--color-text);

  @media (max-width: $breakpoint-tablet) {
    font-size: 22px;
  }

  @media (max-width: $breakpoint-mobile) {
    font-size: 20px;
  }
}

.stat-label {
  margin: 0;
  font-size: 12px;
  color: var(--color-text-secondary);

  @media (max-width: $breakpoint-mobile) {
    font-size: 11px;
  }
}

/* Charts Grid */
.charts-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(360px, 100%), 1fr));
  gap: 20px;
  width: 100%;
  align-items: start;

  > * { min-width: 0; }
}

.chart-container {
  background: var(--color-main-background);
  border: 1px solid var(--color-border);
  border-radius: 12px;
  padding: 24px;
  box-shadow: 0 2px 8px var(--color-box-shadow, rgba(0, 0, 0, 0.1));
  display: flex;
  flex-direction: column;
  min-width: 0;

  @media (max-width: $breakpoint-tablet) {
    padding: 16px;
  }

  @media (max-width: $breakpoint-mobile) {
    padding: 12px;
  }

  .chart-title {
    margin: 0 0 16px 0;
    font-size: 16px;
    font-weight: 600;
    color: var(--color-text);

    @media (max-width: $breakpoint-tablet) {
      font-size: 14px;
      margin-bottom: 12px;
    }

    @media (max-width: $breakpoint-mobile) {
      font-size: 13px;
      margin-bottom: 10px;
    }
  }
}

.upcoming-list {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.upcoming-item {
  display: flex;
  justify-content: space-between;
  align-items: baseline;
  /* in a narrow card the date/years drop below the name instead of running out of the card */
  flex-wrap: wrap;
  column-gap: 12px;
  row-gap: 2px;
  padding: 10px 0;
  border-bottom: 1px solid var(--color-border);

  &:last-child {
    border-bottom: none;
  }
}

.upcoming-name {
  color: var(--color-text);
  font-weight: 600;
  font-size: 14px;
}

.upcoming-detail {
  color: var(--color-text-secondary);
  font-size: 13px;
  margin-left: auto;
}

.upcoming-empty {
  color: var(--color-text-secondary);
  font-size: 13px;
  margin: 0;
}

.subscribe-hint {
  margin: 0 0 12px 0;
  font-size: 13px;
  color: var(--color-text-secondary);
}

.chart-wrapper {
  position: relative;
  width: 100%;
  min-width: 0;
  min-height: 300px;
  display: flex;
  align-items: center;
  overflow: hidden;

  @media (max-width: $breakpoint-mobile) {
    min-height: 250px;
  }
}

/* Dark Mode Support */
@media (prefers-color-scheme: dark) {
  .stat-widget {
    background: var(--color-background, #1a1a1a);
    border-color: var(--color-border, rgba(255, 255, 255, 0.1));

    &:hover {
      background: var(--color-background-hover, rgba(255, 255, 255, 0.05));
    }
  }

  .chart-container {
    background: var(--color-background, #1a1a1a);
    border-color: var(--color-border, rgba(255, 255, 255, 0.1));
  }
}
</style>
