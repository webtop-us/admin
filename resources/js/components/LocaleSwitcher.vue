<script setup lang="ts">
import { Globe } from 'lucide-vue-next';
import { computed, nextTick, ref } from 'vue';
import AppSelect from '@/components/AppSelect.vue';
import { t } from '@/lib/i18n';

withDefaults(
    defineProps<{
        /** Draw it as one of the topbar's borderless buttons, with the language code from `sm` up and only the globe below it, and open the list to the left. */
        compact?: boolean;
    }>(),
    { compact: false },
);

const config = window.AdminConfig;
const localeForm = ref<HTMLFormElement>();
const selectedLocale = ref(config.locale);
/** Such as EN, or PT-BR for pt_BR. */
const localeCode = computed(() => selectedLocale.value.replace('_', '-').toUpperCase());
const localeOptions = Object.entries(config.locales).map(([value, label]) => ({ value, label }));

/**
 * Post the choice as a normal form, because translations are sent with the page.
 */
async function changeLocale(locale: string | number | null | (string | number)[]): Promise<void> {
    selectedLocale.value = String(locale);

    await nextTick();

    localeForm.value?.submit();
}
</script>

<template>
    <form ref="localeForm" method="POST" :action="config.localeUrl" :class="compact ? 'flex-none' : 'w-36 max-w-[38vw]'">
        <input type="hidden" name="_token" :value="config.csrfToken" />
        <input type="hidden" name="locale" :value="selectedLocale" />
        <AppSelect
            :model-value="selectedLocale"
            :options="localeOptions"
            :clearable="false"
            :aria-label="t('language')"
            input-id="admin-locale"
            :align="compact ? 'end' : 'start'"
            :class="compact && '[&_[data-select-chevron]]:hidden'"
            :trigger-class="compact ? 'admin-topbar-button text-sm sm:w-auto sm:px-2.5' : undefined"
            :title="compact ? `${t('language')}: ${config.locales[selectedLocale]}` : undefined"
            @update:model-value="changeLocale"
        >
            <template #trigger>
                <span v-if="compact" class="flex items-center gap-1.5">
                    <Globe class="size-[1.125rem] flex-none" aria-hidden="true" />
                    <span class="text-xs font-medium max-sm:hidden" aria-hidden="true" data-locale-code>{{ localeCode }}</span>
                    <span class="sr-only">{{ config.locales[selectedLocale] }}</span>
                </span>
                <span v-else class="flex items-center gap-2">
                    <Globe class="size-4 flex-none text-muted" aria-hidden="true" />
                    <span class="truncate">{{ config.locales[selectedLocale] }}</span>
                </span>
            </template>
        </AppSelect>
    </form>
</template>
