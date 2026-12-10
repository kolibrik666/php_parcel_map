<script setup lang="ts">
const paths = {
  plus: 'M12 5v14M5 12h14',
  minus: 'M5 12h14',
  country: 'M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5',
  locate: 'M12 2v3M12 19v3M2 12h3M19 12h3M12 19a7 7 0 1 0 0-14 7 7 0 0 0 0 14ZM12 14.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5Z',
  layers: 'M12 3 2 8l10 5 10-5-10-5ZM2 13l10 5 10-5',
  map: 'M9 4 3 6v14l6-2 6 2 6-2V4l-6 2-6-2ZM9 4v14M15 6v14',
  terrain: 'M3 19 9 9l4 6 3-4 5 8H3Z',
  grid: 'M4 4h16v16H4zM4 10h16M10 4v16M15 10v10',
  search: 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14ZM20 20l-4-4',
  close: 'M6 6l12 12M18 6 6 18',
  external: 'M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5',
  logo: 'M4 4h16v16H4zM4 11h9M13 4v16',
}
defineProps<{ name: keyof typeof paths }>()
</script>

<template>
  <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path :d="paths[name]" /></svg>
</template>

<style scoped>
.icon {
  width: 20px;
  height: 20px;
  flex: none;
  fill: none;
  stroke: currentColor;
  stroke-width: 2;
  stroke-linecap: round;
  stroke-linejoin: round;
}
</style>
