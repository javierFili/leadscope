<script setup>
import { Scale, CircleCheck, CircleX, Plus } from 'lucide-vue-next';
import PageHeader from '@/Components/PageHeader.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { useBreadcrumbs } from '@/composables/useBreadcrumbs';
import { t } from '@/i18n';

defineProps({ providers: Array });
useBreadcrumbs(() => [{ label: t('Analysis') }, { label: t('Provider Benchmark') }]);
const planned = ['OpenStreetMap (Overpass)', 'TomTom Search', 'PagineGialle'];
</script>

<template>
  <PageHeader :title="$t('Provider Benchmark')" :subtitle="$t('Registered discovery providers, their capabilities and data policies.')" />
  <div class="row g-3">
    <div v-for="p in providers" :key="p.name" class="col-lg-6">
      <div class="card h-100">
        <div class="card-header"><div class="card-title"><Scale />{{ p.capabilities.label ?? p.name }}</div>
          <StatusBadge :label="p.available ? $t('Configured') : $t('Not configured')" :tone="p.available ? 'success' : 'warning'" /></div>
        <div class="card-body">
          <dl class="kv compact">
            <dt>{{ $t('Text search') }}</dt><dd><component :is="p.capabilities.text_search ? CircleCheck : CircleX" :class="p.capabilities.text_search ? 'text-success' : 'text-3'" style="width:16px" /></dd>
            <dt>{{ $t('Nearby search') }}</dt><dd><component :is="p.capabilities.nearby_search ? CircleCheck : CircleX" :class="p.capabilities.nearby_search ? 'text-success' : 'text-3'" style="width:16px" /></dd>
            <dt>{{ $t('Max results') }}</dt><dd>{{ $t(':max per search (:size per page)', { max: p.capabilities.max_results, size: p.capabilities.page_size }) }}</dd>
            <dt>{{ $t('Returns emails') }}</dt><dd>{{ p.capabilities.returns_email ? $t('Yes') : $t('No') }}</dd>
            <dt>{{ $t('Retention') }}</dt><dd>{{ p.policy.retention_days ? $t(':count days', { count: p.policy.retention_days }) : $t('No limit') }}; {{ $t('kept indefinitely: :fields', { fields: p.policy.permanent_fields.join(', ') || '—' }) }}</dd>
            <dt>{{ $t('Attribution') }}</dt><dd>{{ p.policy.attribution || '—' }}</dd>
          </dl>
        </div>
      </div>
    </div>
    <div class="col-lg-6">
      <div class="card h-100">
        <div class="card-header"><div class="card-title"><Plus />{{ $t('Prepared for future providers') }}</div></div>
        <div class="card-body">
          <p class="text-2 fs-xs">{{ $t('New providers implement :interfaces and are registered in :file.', { interfaces: 'DiscoveryProviderInterface + HasPersistencePolicy', file: 'config/discovery.php' }) }} {{ $t('Benchmark comparisons (coverage, duplicates, contact completeness) will appear here once a second provider is configured.') }}</p>
          <ul class="mb-0 fs-xs text-2"><li v-for="name in planned" :key="name">{{ name }} — {{ $t('not implemented') }}</li></ul>
        </div>
      </div>
    </div>
  </div>
</template>
