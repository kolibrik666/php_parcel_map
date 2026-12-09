<script setup lang="ts">
import { computed } from 'vue'

export type Row = [label: string, value: string | number | null | undefined]

const props = defineProps<{ title: string; rows: Row[] }>()
// Unknown values are left out instead of shown as empty lines.
const shown = computed(() => props.rows.filter(([, value]) => value !== null && value !== undefined && value !== ''))
</script>

<template>
  <section class="info">
    <h3>{{ title }}</h3>
    <table>
      <tbody>
        <tr v-for="[label, value] in shown" :key="label">
          <th scope="row">{{ label }}</th>
          <td>{{ typeof value === 'number' ? value.toLocaleString('cs-CZ') : value }}</td>
        </tr>
      </tbody>
    </table>
  </section>
</template>

<style scoped>
.info {
  display: flex;
  flex-direction: column;
  gap: 8px;
}
h3 {
  margin: 0;
  font-size: 15px;
  font-weight: 700;
  color: var(--accent);
}
table {
  width: 100%;
  border-collapse: collapse;
  border: 1px solid var(--line-strong);
  font-size: 13.5px;
  line-height: 1.35;
}
tr:nth-child(odd) {
  background: #f3f6f4;
}
th,
td {
  padding: 7px 10px;
  text-align: left;
  vertical-align: top;
}
th {
  width: 44%;
  font-weight: 400;
  color: var(--muted);
}
td {
  color: var(--ink);
  overflow-wrap: anywhere;
}
</style>
