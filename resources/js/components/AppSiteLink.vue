<script setup lang="ts">
import { ExternalLink } from 'lucide-vue-next';
import { t } from '@/lib/i18n';

/** The topbar's link to the host's public site, from admin.site_url. It draws nothing without an address, and opens a new tab, so unsaved form changes stay. */
const siteUrl = window.AdminConfig.siteUrl ?? null;
</script>

<template>
    <a
        v-if="siteUrl"
        :href="siteUrl"
        target="_blank"
        rel="noopener"
        class="inline-flex size-[2.375rem] flex-none cursor-pointer items-center justify-center rounded-md border border-line bg-surface text-muted shadow-control transition-colors hover:bg-raised hover:text-ink"
        :aria-label="`${t('view_site')} ${t('opens_in_new_tab')}`"
        :title="t('view_site')"
        data-site-link
    >
        <ExternalLink class="size-4" aria-hidden="true" />
    </a>
</template>
