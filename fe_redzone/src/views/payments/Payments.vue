<script setup>
import { ref, onMounted, watch, computed } from "vue"
import debounce from "lodash/debounce"

import {
  fetchPayments,
  createPayment,
  updatePayment,
  deletePayment,
} from "@/services/payments"

import { fetchSubscriptionOptions } from "@/services/subscriptions"
import { businessDate } from "@/helpers/operations"
import { newRequestKey } from "@/helpers/requestKey"
import { formatIsoToReadable } from "@/helpers/dateUtils"

/*
|--------------------------------------------------------------------------
| STATE
|--------------------------------------------------------------------------
*/
const loading = ref(false)
const loadingSubs = ref(false)
const saving = ref(false)
const formError = ref("")
const dialog = ref(false)

const payments = ref([])
const subscriptions = ref([])

const page = ref(1)
const perPage = ref(10)
const totalItems = ref(0)
const sortBy = ref('payment_date')
const sortDir = ref('desc')

const search = ref("")
const paymentTypeFilter = ref(null)
const dateFrom = ref("")
const dateTo = ref("")

const subscriptionSearch = ref("")

const form = ref({
  id: null,
  subscription_id: null,
  amount: null,
  payment_date: "",
  payment_type: "",
  remarks: "",
})

/*
|--------------------------------------------------------------------------
| OPTIONS
|--------------------------------------------------------------------------
*/
const paymentTypeOptions = [
  { label: "All", value: null },
  { label: "Payment", value: "payment" },
  { label: "Offset", value: "offset" },
  { label: "Adjustment", value: "adjustment" },
]

const subscriptionOptions = computed(() => subscriptions.value)

const money = v => Number(v ?? 0).toFixed(2)

/*
|--------------------------------------------------------------------------
| LOAD PAYMENTS
|--------------------------------------------------------------------------
*/
const load = async () => {
  loading.value = true
  try {
    const payRes = await fetchPayments({
      page: page.value,
      per_page: perPage.value,
      search: search.value || undefined,
      payment_type: paymentTypeFilter.value || undefined,
      date_from: dateFrom.value || undefined,
      date_to: dateTo.value || undefined,
      sort_by: sortBy.value,
      sort_dir: sortDir.value,
    })

    payments.value =
      payRes.data?.data?.data ??
      payRes.data?.data ??
      payRes.data ??
      []

    totalItems.value =
      payRes.data?.data?.total ??
      payRes.data?.total ??
      payments.value.length

  } finally {
    loading.value = false
  }
}

/*
|--------------------------------------------------------------------------
| LOAD SUBSCRIPTION OPTIONS (🔥 key improvement)
|--------------------------------------------------------------------------
*/
const loadSubscriptionOptions = async (searchValue = "") => {
  loadingSubs.value = true
  try {
    const res = await fetchSubscriptionOptions({
      search: searchValue || undefined,
      limit: 50,
    })

    subscriptions.value = res.data ?? []
  } finally {
    loadingSubs.value = false
  }
}

/*
|--------------------------------------------------------------------------
| DEBOUNCE
|--------------------------------------------------------------------------
*/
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

const debouncedLoad = debounce(() => {
  page.value = 1
  load()
}, 350)

const debouncedSubSearch = debounce((val) => {
  loadSubscriptionOptions(val)
}, 300)

/*
|--------------------------------------------------------------------------
| WATCHERS
|--------------------------------------------------------------------------
*/
watch(search, debouncedLoad)

watch([paymentTypeFilter, dateFrom, dateTo], () => {
  page.value = 1
  load()
})

watch(subscriptionSearch, debouncedSubSearch)

/*
|--------------------------------------------------------------------------
| CRUD
|--------------------------------------------------------------------------
*/
const openCreate = () => {
  formError.value = ""
  form.value = {
    id: null,
    request_key: newRequestKey(),
    subscription_id: null,
    amount: null,
    payment_date: businessDate(),
    payment_type: "payment",
    collector_name: "",
    payment_method: "cash",
    remarks: "",
  }

  dialog.value = true
}

const openEdit = async (p) => {
  form.value = {
    ...p,
    reason: "",
    payment_type: p.payment_type ?? "",
    remarks: p.remarks ?? "",
  }

  dialog.value = true

  // 🔥 ensure selected subscription is loaded
  if (p.subscription_id) {
    await loadSubscriptionOptions()
  }
}

const save = async () => {
  if (saving.value) return
  saving.value = true
  formError.value = ""
  try {
  if (!form.value.subscription_id) {
    alert("Please select a subscription.")
    return
  }

  if (!form.value.amount || Number(form.value.amount) <= 0) {
    alert("Please enter a valid amount.")
    return
  }

  if (!form.value.payment_date) {
    alert("Please select a payment date.")
    return
  }

  if (form.value.id) {
    await updatePayment(form.value.id, form.value)
  } else {
    await createPayment(form.value)
  }

  dialog.value = false
  await load()

  } catch (error) {
    formError.value = Object.values(error.response?.data?.errors || {}).flat().join(" ") || error.response?.data?.message || "Unable to save. Please try again."
  } finally {
    saving.value = false
  }
};

const remove = async (p) => {
  const reason = prompt(`Void payment #${p.id}? Enter the reason. The record will remain in the audit history.`)
  if (!reason) return
  await deletePayment(p.id, reason)
  load()
}

/*
|--------------------------------------------------------------------------
| INIT
|--------------------------------------------------------------------------
*/
onMounted(() => {
  load()
  loadSubscriptionOptions()
})
</script>

<template>
  <div class="card">
    <VCardTitle class="d-flex flex-column flex-md-row align-center justify-space-between gap-3">
      <span>Payments</span>

      <div class="d-flex flex-wrap gap-3 align-center">
        <VTextField
          v-model="search"
          label="Search subscription / remarks"
          variant="outlined"
          density="comfortable"
          prepend-inner-icon="bx-search"
          clearable
          hide-details
          style="min-width: 260px"
        />

        <VSelect
          v-model="paymentTypeFilter"
          :items="paymentTypeOptions"
          item-title="label"
          item-value="value"
          label="Payment Type"
          variant="outlined"
          density="comfortable"
          clearable
          hide-details
          style="min-width: 180px"
        />

        <VTextField
          v-model="dateFrom"
          label="From"
          type="date"
          variant="outlined"
          density="comfortable"
          hide-details
          style="min-width: 160px"
        />

        <VTextField
          v-model="dateTo"
          label="To"
          type="date"
          variant="outlined"
          density="comfortable"
          hide-details
          style="min-width: 160px"
        />

        <VBtn color="primary" @click="openCreate">Add Payment</VBtn>
      </div>
    </VCardTitle>

    <div class="table-responsive text-nowrap">
      <VProgressLinear v-if="loading" indeterminate color="primary" aria-label="Loading records" />
      <VTable :aria-busy="loading">
        <thead>
          <tr>
            <th tabindex="0" @keydown.enter.prevent="setSort('subscriber_name')" @keydown.space.prevent="setSort('subscriber_name')" @click="setSort('subscriber_name')" class="sortable-header">Subscription <VIcon size="16" class="ms-1">{{ sortIcon('subscriber_name') }}</VIcon></th>
            <th tabindex="0" @keydown.enter.prevent="setSort('amount')" @keydown.space.prevent="setSort('amount')" @click="setSort('amount')" class="sortable-header">Amount <VIcon size="16" class="ms-1">{{ sortIcon('amount') }}</VIcon></th>
            <th tabindex="0" @keydown.enter.prevent="setSort('payment_date')" @keydown.space.prevent="setSort('payment_date')" @click="setSort('payment_date')" class="sortable-header">Paid At <VIcon size="16" class="ms-1">{{ sortIcon('payment_date') }}</VIcon></th>
            <th tabindex="0" @keydown.enter.prevent="setSort('payment_type')" @keydown.space.prevent="setSort('payment_type')" @click="setSort('payment_type')" class="sortable-header">Payment Type <VIcon size="16" class="ms-1">{{ sortIcon('payment_type') }}</VIcon></th>
            <th>Remarks</th>
            <th class="text-end">Actions</th>
          </tr>
        </thead>

        <tbody>
          <tr v-for="p in payments" :key="p.id">
            <td>
              <div class="fw-500">{{ p.subscription?.subscriber?.name ?? "—" }} - 
{{ p.subscription?.plan?.name ?? "—" }}</div>
            </td>

            <td>₱{{ money(p.amount) }}</td>
            <td>{{ formatIsoToReadable(p.payment_date) }}</td>

            <td>
              <VChip
                size="small"
                :color="
                  p.payment_type === 'payment'
                    ? 'success'
                    : p.payment_type === 'offset'
                    ? 'warning'
                    : 'secondary'
                "
              >
                {{ p.payment_type || "—" }}
              </VChip>
            </td>

            <td><small class="d-block">#{{ p.id }} / {{ p.collector_name || "Unassigned" }} / {{ (p.payment_method === "qrph" ? "QR Ph" : p.payment_method) || "unspecified" }}</small>{{ p.remarks || "—" }}</td>

            <td class="text-end">
              <small v-if="p.gateway_request_id">Verified online payment</small>
              <VBtn v-if="!p.gateway_request_id" size="small" variant="outlined" class="me-1" @click="openEdit(p)">
                Edit
              </VBtn>
              <VBtn v-if="!p.gateway_request_id" size="small" color="error" variant="outlined" @click="remove(p)">
                Void
              </VBtn>
            </td>
          </tr>

          <tr v-if="!loading && payments.length === 0">
            <td colspan="6" class="text-center text-muted py-4">No payments match these filters. Try another date or search.</td>
          </tr>
        </tbody>
      </VTable>

      <div class="d-flex flex-column flex-sm-row align-center justify-space-between px-4 py-3 gap-3">
        <VPagination
          v-model="page"
          :length="Math.ceil(totalItems / perPage) || 1"
          @update:modelValue="load"
          :totalVisible="5"
          rounded="lg"
          variant="flat"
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

  <VDialog v-model="dialog" persistent max-width="700">
    <VCard>
      <VCardTitle>{{ form.id ? "Edit Payment" : "Add Payment" }}</VCardTitle>

      <VCardText>
        <VTextField v-model="form.collector_name" label="Collected by" hint="Name of the person who received this payment." class="mb-3" />
        <VSelect v-model="form.payment_method" label="Payment method" :items="['cash', 'gcash', 'bank', 'unspecified']" class="mb-3" />
        <VTextarea v-if="form.id" v-model="form.reason" label="Reason for correction (required)" rows="2" class="mb-3" />
        <VAlert v-if="formError" type="error" class="mb-4">{{ formError }}</VAlert>
        <VRow>
          <VCol cols="12">
            <VAutocomplete
  v-model="form.subscription_id"
  :items="subscriptionOptions"
  item-title="label"
  item-value="value"
  v-model:search="subscriptionSearch"
  :loading="loadingSubs"
  label="Subscription"
  variant="outlined"
  clearable
/>
          </VCol>

          <VCol cols="12" md="6">
            <VTextField
              label="Amount"
              type="number"
              v-model.number="form.amount"
              variant="outlined"
            />
          </VCol>

          <VCol cols="12" md="6">
            <VTextField
              label="Paid At"
              type="date"
              v-model="form.payment_date"
              variant="outlined"
            />
          </VCol>

          <VCol cols="12" md="6">
            <VSelect
              label="Payment Type"
              v-model="form.payment_type"
              :items="['payment', 'offset', 'adjustment']"
              variant="outlined"
            />
          </VCol>

          <VCol cols="12" md="6">
            <VTextarea
              label="Remarks"
              rows="2"
              v-model="form.remarks"
              variant="outlined"
            />
          </VCol>
        </VRow>
      </VCardText>

      <VCardActions>
        <VSpacer />
        <VBtn variant="tonal" :disabled="saving" @click="dialog = false">Cancel</VBtn>
        <VBtn color="primary" :loading="saving" :disabled="saving" @click="save">Save</VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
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