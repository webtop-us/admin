<!-- The bar above every screen. It has the breadcrumbs, the search, the link to the site, system information, language and theme. The user and Log out are at the bottom of the sidebar. -->
<script setup lang="ts">
import { RouterLink } from 'vue-router';
import AppGlobalSearch from '@/components/AppGlobalSearch.vue';
import AppSiteLink from '@/components/AppSiteLink.vue';
import AppSlot from '@/components/AppSlot.vue';
import AppSystemInfo from '@/components/AppSystemInfo.vue';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';
import { t } from '@/lib/i18n';
import { icon } from '@/lib/icons';

interface Breadcrumb {
    label: string;
    to?: string | Record<string, unknown>;
}

/**
 * userName, accountTo, logoutUrl and csrfToken are still passed, so a published topbar
 * can keep showing them, but this one leaves them to the sidebar.
 */
defineProps<{
    breadcrumbs: Breadcrumb[];
    userName: string | null;
    /** The account page, or null when it is off. */
    accountTo?: string | Record<string, unknown> | null;
    logoutUrl: string;
    csrfToken: string;
    theme: 'light' | 'dark';
    hasLocaleChoice: boolean;
}>();

defineEmits<{ 'toggle-theme': [] }>();
</script>

<template>
    <!-- A floating panel. The layout keeps it in view and gives it the gap around it. -->
    <header class="flex items-center gap-0.5 rounded-2xl bg-surface px-3 py-2 text-sm shadow-panel sm:grid sm:grid-cols-[1fr_auto_1fr] sm:gap-4 md:gap-3 md:px-4 lg:gap-4">
        <div class="flex min-w-0 flex-1 items-center gap-2">
            <!-- The button that opens the drawer, shown below the md breakpoint. Keep it in a replaced topbar. -->
            <slot name="menu-button" />

            <nav class="hidden min-w-0 items-center gap-1.5 text-muted sm:flex" :aria-label="t('breadcrumb')">
                <template v-for="(crumb, index) in breadcrumbs" :key="index">
                    <span v-if="index > 0" aria-hidden="true">/</span>
                    <RouterLink
                        v-if="crumb.to"
                        :to="crumb.to"
                        class="truncate hover:text-ink"
                        :class="{ 'font-medium text-ink': index === breadcrumbs.length - 1 }"
                    >
                        {{ crumb.label }}
                    </RouterLink>
                    <span v-else class="truncate font-medium text-ink" aria-current="page">{{ crumb.label }}</span>
                </template>
            </nav>

            <AppSlot name="topbar.start" />
        </div>

        <!-- From sm, the search sits in the middle column, centred on the bar while the sides leave room. The sides never shrink below their controls, so nothing overlaps. -->
        <div class="flex justify-center">
            <AppGlobalSearch />
        </div>

        <!-- Borderless buttons in a tight group, so the search stays the strongest control. The negative margin puts the last icon, not its box, in line with the bar's padding. -->
        <div class="-mr-1.5 flex flex-none items-center justify-end gap-0.5">
            <AppSlot name="topbar.end" />

            <!-- Draws nothing while admin.site_url is off. -->
            <AppSiteLink />

            <!-- Draws nothing for admins who may not open it. -->
            <AppSystemInfo />

            <LocaleSwitcher v-if="hasLocaleChoice" compact />

            <button
                type="button"
                class="admin-topbar-button"
                :aria-label="t('toggle_theme')"
                :title="t('toggle_theme')"
                data-theme-toggle
                @click="$emit('toggle-theme')"
            >
                <component :is="icon(theme === 'dark' ? 'sun' : 'moon')" class="size-[1.125rem]" aria-hidden="true" />
            </button>
        </div>
    </header>
</template>
