<script setup>
import { onMounted, ref } from 'vue'
import api from '@/plugins/axios'
import { apiError, peso } from '@/helpers/operations'
const records = ref({ data: [] })
const page = ref(1)
const busy = ref(false)
const error = ref('')
async function load() {
  error.value = ''
  try { records.value = (await api.get('/api/sms-reminders', { params: { page: page.value } })).data }
  catch (e) { error.value = apiError(e) }
}
async function sync(row) {
  busy.value = true; error.value = ''
  try { await api.post(`/api/sms-reminders/${row.id}/sync`); await load() }
  catch (e) { error.value = apiError(e) } finally { busy.value = false }
}
onMounted(load)
</script>
<template>
  <h1 class="text-h4 mb-2">SMS reminders</h1><p>Prepare reminders from Billing &amp; statements or Subscriptions. Pending means OpenSMS accepted the message. Sent means the Android gateway reported sending, not confirmed delivery. Earlier-provider delivery history is retained.</p>
  <VAlert v-if="error" type="error" variant="tonal" class="mb-4">{{ error }}</VAlert>
  <VBtn class="mb-4" :disabled="busy" @click="load">Refresh</VBtn>
  <VCard><VTable><thead><tr><th>Date / Subscriber</th><th>Balance / Due</th><th>Phone / Source</th><th>Status</th><th>Actions</th></tr></thead><tbody>
    <tr v-for="row in records.data" :key="row.id">
      <td>{{ row.reminder_date }}<small class="d-block">{{ row.subscription?.subscriber?.name }} / Subscription #{{ row.subscription_id }}</small></td>
      <td>{{ peso(row.amount_centavos / 100) }}<small class="d-block">Due {{ row.due_date }}</small></td>
      <td>{{ row.phone_masked }}<small class="d-block">{{ row.source }} / {{ row.provider }}</small></td>
      <td><VChip size="small" :color="['sent', 'delivered'].includes(row.status) ? 'success' : ['review', 'failed'].includes(row.status) ? 'warning' : 'info'">{{ row.status }}</VChip><small v-if="row.error" class="d-block" style="max-width:300px;white-space:normal">{{ row.error }}</small><small v-if="row.failure_kind" class="d-block">{{ row.failure_kind }}</small></td>
      <td><VBtn v-if="row.provider === 'opensms' && row.provider_id && !['sent', 'delivered'].includes(row.status)" size="small" variant="outlined" :disabled="busy" @click="sync(row)">Check status</VBtn><small v-else>{{ row.provider_id || 'No confirmed provider ID' }}</small></td>
    </tr><tr v-if="!records.data.length"><td colspan="5" class="pa-6 text-center">No SMS reminders submitted.</td></tr>
  </tbody></VTable><VCardActions><span>{{ records.total || 0 }} reminders · Page {{ page }}</span><VSpacer /><VBtn :disabled="page === 1 || busy" @click="page--; load()">Previous</VBtn><VBtn :disabled="!records.next_page_url || busy" @click="page++; load()">Next</VBtn></VCardActions></VCard>
</template>
