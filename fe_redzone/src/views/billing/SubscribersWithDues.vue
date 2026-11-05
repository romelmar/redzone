<script setup>
import { ref, onMounted, onBeforeUnmount, watch } from "vue"
import debounce from "lodash/debounce"
import api from "@/plugins/axios"
import { useRoute } from 'vue-router'
import StatementActions from '@/components/StatementActions.vue'
import { peso, businessDate, apiError } from '@/helpers/operations'
const route = useRoute()
const error = ref('')

const loading = ref(false)


const dues = ref([])

const page = ref(1)
const perPage = ref(10)
const totalItems = ref(0)
const sortBy = ref('subscriber')
const sortDir = ref('asc')

const search = ref(String(route.query.search || ""))
const month = ref(businessDate().slice(0, 7) + "-01")

const money = peso

let requestNumber = 0
let refreshTimer
const load = async () => {
  const request = ++requestNumber
  loading.value = true
  error.value = ""
  try {
    const { data } = await api.get("/api/billing-statements", {
      params: {
        page: page.value,
        per_page: perPage.value,
        search: search.value || undefined,
        month: month.value || undefined,
        sort_by: sortBy.value,
        sort_dir: sortDir.value,
      },
    })

    if (request !== requestNumber) return
    dues.value = data?.data ?? []
    totalItems.value = data?.total ?? dues.value.length
  } catch (e) { if (request === requestNumber) error.value = apiError(e) } finally {
    if (request === requestNumber) loading.value = false
  }
}

const debouncedLoad = debounce(() => {
  page.value = 1
  load()
}, 350)

watch(search, debouncedLoad)

watch(month, () => {
  page.value = 1
  load()
})



const setSort = (column) => {
  if (sortBy.value === column) {
    sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc'
  } else {
    sortBy.value = column
    sortDir.value = 'asc'
  }
  page.value = 1
  load()
}

const sortIcon = (column) => {
  if (sortBy.value !== column) return 'mdi-swap-vertical'
  return sortDir.value === 'asc' ? 'mdi-arrow-up' : 'mdi-arrow-down'
}

const refreshWhenVisible = () => {
  if (document.visibilityState === 'visible' && !loading.value) load()
}

onBeforeUnmount(() => {
  clearInterval(refreshTimer)
  document.removeEventListener('visibilitychange', refreshWhenVisible)
  window.removeEventListener('focus', refreshWhenVisible)
  debouncedLoad.cancel()
  requestNumber++
})
onMounted(() => {
  refreshTimer = setInterval(refreshWhenVisible, 30000)
  document.addEventListener('visibilitychange', refreshWhenVisible)
  window.addEventListener('focus', refreshWhenVisible)
  load()
})
</script>

<template>
  <div class="card">
    <VAlert v-if="error" type="error" class="ma-4">{{ error }}</VAlert>
    <p class="px-4 pt-4 mb-0">Prepare billing statements and statements of account for active and disconnected subscriptions. For collection follow-up, use <RouterLink to="/account-reports?type=overdue">Overdue accounts</RouterLink>.</p>
    <div class="px-4 pt-4 d-flex flex-column flex-md-row gap-3 align-center justify-space-between mb-2">
      <div class="d-flex flex-wrap gap-3 align-center">
        <VBtn variant="outlined" prepend-icon="bx-refresh" :loading="loading" @click="load">Refresh payments</VBtn>
        <VTextField
          v-model="search"
          label="Search (subscriber, email, plan)"
          variant="outlined"
          density="comfortable"
          prepend-inner-icon="bx-search"
          hide-details
          style="min-width: 260px"
        />

        <VTextField
          v-model="month"
          label="Billing Month"
          type="date"
          variant="outlined"
          density="comfortable"
          hide-details
          style="min-width: 190px"
        />
      </div>
    </div>

    <div class="table-responsive text-nowrap">
      <VProgressLinear v-if="loading" indeterminate color="primary" aria-label="Loading records" />
      <VTable :aria-busy="loading">
        <thead>
          <tr>
            <th tabindex="0" @keydown.enter.prevent="setSort('subscriber')" @keydown.space.prevent="setSort('subscriber')" @click="setSort('subscriber')" class="sortable-header">Subscriber <VIcon size="16" class="ms-1">{{ sortIcon('subscriber') }}</VIcon></th>
            <th tabindex="0" @keydown.enter.prevent="setSort('plan')" @keydown.space.prevent="setSort('plan')" @click="setSort('plan')" class="sortable-header">Plan <VIcon size="16" class="ms-1">{{ sortIcon('plan') }}</VIcon></th>
            <th tabindex="0" @keydown.enter.prevent="setSort('billing_period')" @keydown.space.prevent="setSort('billing_period')" @click="setSort('billing_period')" class="sortable-header">Billing Period <VIcon size="16" class="ms-1">{{ sortIcon('billing_period') }}</VIcon></th>
            <th tabindex="0" @keydown.enter.prevent="setSort('previous_balance')" @keydown.space.prevent="setSort('previous_balance')" @click="setSort('previous_balance')" class="sortable-header">Previous Balance <VIcon size="16" class="ms-1">{{ sortIcon('previous_balance') }}</VIcon></th>
            <th tabindex="0" @keydown.enter.prevent="setSort('monthly_fee')" @keydown.space.prevent="setSort('monthly_fee')" @click="setSort('monthly_fee')" class="sortable-header">Monthly Fee <VIcon size="16" class="ms-1">{{ sortIcon('monthly_fee') }}</VIcon></th>
            <th>Add-ons</th>
            <th>Credits</th>
            <th>Payments received</th>
            <th tabindex="0" @keydown.enter.prevent="setSort('total_due')" @keydown.space.prevent="setSort('total_due')" @click="setSort('total_due')" class="sortable-header">Total Due <VIcon size="16" class="ms-1">{{ sortIcon('total_due') }}</VIcon></th>
            <th class="text-end">Actions</th>
          </tr>
        </thead>

        <tbody>
          <tr v-for="d in dues" :key="d.subscription_id">
            <td>
              <div class="fw-500">{{ d.subscriber }}</div>
              <div class="text-caption text-medium-emphasis">
                {{ d.subscriber_email || "—" }}
              </div>
            </td>

            <td>
              <div class="fw-500">{{ d.plan }}</div>
              <div class="text-caption text-medium-emphasis" v-if="d.speed">
                {{ d.speed }} Mbps
              </div>
            </td>

            <td>{{ d.billing_period }}</td>
            <td>{{ money(d.previous_balance) }}</td>
            <td>{{ money(d.monthly_fee) }}</td>
            <td>{{ money(d.addons_amount) }}</td>
            <td>-{{ money(d.credits_amount) }}</td>
            <td class="text-success">
              <strong>{{ d.payments_amount > 0 ? '\u2212' : '' }}{{ money(d.payments_amount) }}</strong>
              <div v-if="d.payments_amount > 0" class="text-caption">Received this billing month</div>
            </td>
            <td>
              <strong>{{ money(d.total_due) }}</strong>
              <div><VChip size="small" :color="d.total_due <= 0 ? 'success' : 'warning'" variant="tonal">{{ d.total_due <= 0 ? 'Paid' : (d.payments_amount > 0 ? 'Partially paid' : 'Unpaid') }}</VChip></div>
            </td>

            <td class="text-end">
              <StatementActions :subscription-id="d.subscription_id" :email="d.subscriber_email" :month="month" />
            </td>
          </tr>

          <tr v-if="!loading && dues.length === 0">
            <td colspan="10" class="text-center text-muted py-4">
              No subscriptions match these filters.
            </td>
          </tr>
        </tbody>
      </VTable>

      <div class="d-flex flex-column flex-sm-row align-center justify-space-between px-4 py-3 gap-3">
        <VPagination
          v-model="page"
          :length="Math.ceil(totalItems / perPage) || 1"
          @update:modelValue="load"
          totalVisible="5"
          color="primary"
          class="pagination-sneat"
        />

        <div class="d-flex align-center">
          <span class="me-2 text-body-2">Rows per page:</span>

          <VSelect
            v-model="perPage"
            :items="[10, 20, 50, 100]"
            density="comfortable"
            variant="outlined"
            hide-details
            class="sneat-rows-select"
            style="max-width: 110px"
            @update:modelValue="() => { page = 1; load() }"
          />
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.pagination-sneat .v-pagination__item,
.pagination-sneat .v-pagination__first,
.pagination-sneat .v-pagination__last,
.pagination-sneat .v-pagination__next,
.pagination-sneat .v-pagination__prev {
  border-radius: 8px !important;
  min-width: 38px !important;
  height: 38px !important;
  font-weight: 500;
  box-shadow: var(--v-shadow-2);
  transition: all 0.2s ease-in-out;
}

.pagination-sneat .v-pagination__item:hover {
  background-color: rgba(var(--v-theme-primary), 0.1) !important;
  transform: translateY(-2px);
}

.pagination-sneat .v-pagination__item--is-active {
  background-color: rgb(var(--v-theme-primary)) !important;
  color: white !important;
  box-shadow: var(--v-shadow-4);
}

.sneat-rows-select .v-field {
  border-radius: 8px !important;
}
</style>
