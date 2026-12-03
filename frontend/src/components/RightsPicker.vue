<script setup lang="ts">
import { computed } from 'vue'
import type { Role } from '../types'

/**
 * Droits d'un compte : Planning, Pédagogie, Administration (cumulables) ;
 * ou Consultation (lecture seule, sans les autres). Sans case cochée : encadrant.
 */
const roles = defineModel<Role[]>({ required: true })
defineProps<{ disabled?: boolean }>()
const RIGHTS: { role: Role; label: string; help: string }[] = [
  { role: 'ROLE_PLANNING', label: 'Planning', help: 'créneaux, bassins, exceptions, directeurs de plongée, partage du planning, création des sections' },
  { role: 'ROLE_TRAINING', label: 'Pédagogie', help: 'tous les stagiaires, encadrants et responsables des sections, cursus, examens' },
  { role: 'ROLE_ADMIN', label: 'Administration', help: 'comptes, import, « voir en tant que » — et tous les autres droits' },
]
const viewer = computed({
  get: () => roles.value.includes('ROLE_VIEWER'),
  set: (v: boolean) => (roles.value = v ? ['ROLE_VIEWER'] : []),
})
function toggle(r: Role, on: boolean) {
  roles.value = on ? [...roles.value.filter((x) => x !== r), r] : roles.value.filter((x) => x !== r)
}
</script>

<template>
  <fieldset class="rights">
    <legend>Droits dans l'application</legend>
    <p class="muted small">Sans case cochée : <strong>encadrant</strong> (planning, DP, ses sections et leurs stagiaires, bouteilles).</p>
    <label v-for="r in RIGHTS" :key="r.role" class="check" :class="{ off: viewer }">
      <input type="checkbox" :checked="roles.includes(r.role) || (r.role !== 'ROLE_ADMIN' && roles.includes('ROLE_ADMIN'))" :disabled="disabled || viewer || (r.role !== 'ROLE_ADMIN' && roles.includes('ROLE_ADMIN'))"
        @change="toggle(r.role, ($event.target as HTMLInputElement).checked)" />
      <span><strong>{{ r.label }}</strong> — {{ r.help }}</span>
    </label>
    <label class="check view">
      <input v-model="viewer" type="checkbox" :disabled="disabled" />
      <span><strong>Consultation seule</strong> — pour le bureau (président, secrétaire…) : voit tout, ne modifie rien, n'est pas encadrant</span>
    </label>
  </fieldset>
</template>

<style scoped>
.rights { border: 1px solid var(--line); border-radius: 10px; padding: .6rem .75rem .75rem; display: flex; flex-direction: column; gap: .45rem; margin: 0 }
.rights legend { font-weight: 600; font-size: .9rem; padding: 0 .3rem }
.small { font-size: .82rem; margin: 0 }
.check { display: flex; align-items: flex-start; gap: .5rem; font-size: .9rem }
.check input { margin-top: .15rem }
.check.off { opacity: .5 }
.view { border-top: 1px dashed var(--line); padding-top: .45rem }
</style>
