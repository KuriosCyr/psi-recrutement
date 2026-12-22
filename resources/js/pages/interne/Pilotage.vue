<script setup lang="ts">
import Page from '@/components/app/Page.vue';
import PilotageBlocs from '@/components/app/PilotageBlocs.vue';

defineProps<{ stats: any }>();
</script>

<template>
    <Page
        title="Pilotage du recrutement"
        subtitle="Indicateurs calculés en direct à partir des dossiers."
    >
        <template #actions
            ><a href="/interne/pilotage/export" class="btn-secondaire"
                >Exporter (Excel)</a
            ></template
        >
        <PilotageBlocs :stats="stats" />
    </Page>
</template>
