<script setup lang="ts">
import { onMounted, ref } from 'vue'

const status = ref('loading…')

onMounted(async () => {
  try {
    const res = await fetch('/api/health')
    const data: { status: string } = await res.json()
    status.value = data.status
  } catch {
    status.value = 'API unreachable'
  }
})
</script>

<template>
  <main>
    <h1>Parcel Map</h1>
    <p>API status: {{ status }}</p>
  </main>
</template>
