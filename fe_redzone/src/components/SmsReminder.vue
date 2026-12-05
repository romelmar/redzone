<script setup>
import { ref } from 'vue'
import api from '@/plugins/axios'
import { apiError } from '@/helpers/operations'
const props = defineProps({ subscriptionId: { type: Number, required: true } })
const dialog = ref(false)
const busy = ref(false)
const preview = ref(null)
const enabled = ref(false)
const note = ref('')
const error = ref('')
const success = ref('')
const base = () => `/api/subscriptions/${props.subscriptionId}/sms-reminder`
async function open() {
  dialog.value = true; busy.value = true; error.value = ''; success.value = ''; note.value = ''; preview.value = null
  try { preview.value = (await api.post(base() + '/preview')).data; enabled.value = preview.value.opted_in }
  catch (e) { error.value = apiError(e) } finally { busy.value = false }
}
async function save() {
  busy.value = true; error.value = ''; success.value = ''
  try {
    preview.value = (await api.put(base() + '/preference', { enabled: enabled.value, consent_note: note.value || null })).data
    enabled.value = preview.value.opted_in; success.value = 'SMS preference saved for this subscriber’s subscriptions.'
  } catch (e) { error.value = apiError(e) } finally { busy.value = false }
}
async function send() {
  if (!window.confirm(`Send this billing reminder to ${preview.value.phone}? Your gateway SIM's SMS charges or plan limits may apply.`)) return
  busy.value = true; error.value = ''; success.value = ''
  try {
    const { data } = await api.post(base(), { preview_key: preview.value.preview_key })
    if (['failed', 'review'].includes(data.status)) error.value = data.error || 'This reminder needs review in SMS reminders.'
    else success.value = `Reminder #${data.id}: ${data.status}. OpenSMS acceptance is not a delivery confirmation. Repeated sends reuse today’s existing reminder.`
  } catch (e) { error.value = apiError(e) } finally { busy.value = false }
}
</script>
<template>
  <VBtn size="small" variant="outlined" prepend-icon="bx-message" @click="open">SMS reminder</VBtn>
  <VDialog v-model="dialog" max-width="640" :persistent="busy" scrollable><VCard><VCardTitle>Payment reminder / Subscription #{{ subscriptionId }}</VCardTitle><VCardText>
    <VProgressLinear v-if="busy" indeterminate aria-label="Preparing SMS reminder" />
    <VAlert v-if="error" type="error" variant="tonal" class="my-4">{{ error }}</VAlert>
    <VAlert v-if="success" type="info" variant="tonal" class="my-4">{{ success }}</VAlert>
    <template v-if="preview">
      <p>Mobile number: {{ preview.phone || 'Missing or invalid. Update the subscriber record.' }}</p>
      <VSwitch v-model="enabled" :disabled="busy" label="Subscriber has opted in to billing reminders" />
      <VTextField v-if="enabled" v-model="note" :disabled="busy" label="How and when consent was confirmed" maxlength="1000" />
      <VBtn variant="outlined" :disabled="busy || (enabled && note.trim().length < 3)" @click="save">Save preference</VBtn>
      <p class="text-caption mt-3">Applies to this subscriber’s subscriptions. Turn off if they ask to stop. A changed mobile number requires fresh confirmation. Messages already accepted by OpenSMS may still be sent.</p>
      <VAlert v-if="!preview.configured" type="warning" variant="tonal" class="my-4">OpenSMS sending is disabled or not configured.</VAlert>
      <VAlert v-if="preview.reason" type="info" variant="tonal" class="my-4">{{ preview.reason }}</VAlert>
      <VTextarea :model-value="preview.message" label="Reminder preview" readonly rows="5" class="mt-4" />
      <p class="text-caption">Long messages may use multiple SMS segments. At most one reminder is submitted per subscription per Philippine calendar day. Automatic reminders run on the due date when enabled.</p>
    </template>
  </VCardText><VCardActions><VBtn :disabled="busy" @click="dialog = false">Close</VBtn><VSpacer /><VBtn :disabled="busy || !preview?.eligible || !preview?.configured || enabled !== preview?.opted_in" :loading="busy" @click="send">Send reminder now</VBtn></VCardActions></VCard></VDialog>
</template>
