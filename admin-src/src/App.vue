<script setup lang="ts">
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import AppShell from './components/AppShell.vue'
import ConfirmDialog from './components/ConfirmDialog.vue'

const route = useRoute()
const isBare = computed(() => route.name === 'login' || route.meta.bare === true)
</script>

<template>
  <component :is="isBare ? 'div' : AppShell">
    <router-view />
  </component>
  <ConfirmDialog />
</template>
