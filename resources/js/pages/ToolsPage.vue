<script setup lang="ts">
import { CircleAlert, CircleCheck, LoaderCircle, TriangleAlert, X } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';
import AppButton from '@/components/AppButton.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { api, ApiError } from '@/lib/api';
import { t } from '@/lib/i18n';
import { icon } from '@/lib/icons';
import { showNotice } from '@/lib/state';
import NotFoundPage from '@/pages/NotFoundPage.vue';
import type { ToolDefinition, ToolListing, ToolRunResult } from '@/types';

/**
 * The Tools screen from admin.tools: buttons that run the app's Artisan commands, such as clearing the caches, and the host's own tools,
 * grouped under headings, with Run buttons only for admins who may run them, with the status of the caches, drivers and maintenance mode above them. After each run, the result and any
 * output stay on the page until the next run, and the list is asked again, since a tool can change which tools are shown.
 */
const isAvailable = (window.AdminConfig.tools ?? null) !== null;

const listing = ref<ToolListing | null>(null);
const isLoading = ref(true);
const loadError = ref<string | null>(null);

const running = ref<string | null>(null);
const pendingTool = ref<ToolDefinition | null>(null);
const lastResult = ref<{ tool: string; result: ToolRunResult } | null>(null);

/** The tools under each heading, with the headings in the order their first tool came. */
const canRun = computed(() => listing.value?.abilities.run ?? false);

const groups = computed(() => {
    const byGroup = new Map<string, ToolDefinition[]>();

    for (const tool of listing.value?.data ?? []) {
        byGroup.set(tool.group, [...(byGroup.get(tool.group) ?? []), tool]);
    }

    return [...byGroup.entries()].map(([label, tools]) => ({ label, tools }));
});

const toneClasses: Record<string, string> = {
    on: 'bg-success',
    off: 'bg-line',
    warning: 'bg-warning',
};

async function load(): Promise<void> {
    loadError.value = null;

    try {
        listing.value = await api.tools();
    } catch (error) {
        loadError.value = (error as ApiError).message;
    } finally {
        isLoading.value = false;
    }
}

function choose(tool: ToolDefinition): void {
    if (tool.confirm === null) {
        void run(tool);
    } else {
        pendingTool.value = tool;
    }
}

async function run(tool: ToolDefinition): Promise<void> {
    running.value = tool.key;

    try {
        const result = await api.runTool(tool.key);
        const message = result.message ?? (result.failed ? t('tools_failed') : t('tools_done', { tool: tool.label }));

        lastResult.value = { tool: tool.label, result: { ...result, message } };
        showNotice(message, result.failed ? 'error' : 'success');
    } catch (error) {
        showNotice((error as ApiError).message, 'error');
    } finally {
        running.value = null;
        pendingTool.value = null;
    }

    await load();
}

onMounted(() => {
    if (isAvailable) {
        void load();
    }
});
</script>

<template>
    <NotFoundPage v-if="!isAvailable" />
    <div v-else class="max-w-5xl">
        <h1 class="text-2xl font-semibold tracking-tight">{{ t('tools') }}</h1>

        <p v-if="loadError" role="alert" class="mt-4 text-sm text-danger">{{ loadError }}</p>
        <p v-else-if="isLoading" class="mt-4 text-sm text-muted" role="status">{{ t('tools_loading') }}</p>

        <template v-else-if="listing">
            <p
                v-if="listing.maintenance_bypass_url"
                class="mt-5 flex items-start gap-2.5 rounded-lg bg-warning-soft px-4 py-3 text-sm break-all text-ink"
                role="status"
                data-tools-maintenance
            >
                <TriangleAlert class="mt-0.5 size-4 flex-none text-warning" aria-hidden="true" />
                <span>{{ t('tools_maintenance_bypass', { url: listing.maintenance_bypass_url }) }}</span>
            </p>

            <section class="mt-5 rounded-lg bg-surface px-5 py-4 shadow-card" :aria-label="t('tools_status')" data-tools-status>
                <h2 class="text-xs font-medium tracking-wide text-muted uppercase">{{ t('tools_status') }}</h2>
                <dl class="mt-3 grid grid-cols-2 gap-x-6 gap-y-3 text-sm sm:grid-cols-4">
                    <div v-for="item in listing.status" :key="item.key" class="min-w-0">
                        <dt class="truncate text-xs text-muted">{{ item.label }}</dt>
                        <dd class="mt-0.5 flex items-center gap-1.5 font-medium text-ink">
                            <span v-if="item.tone" class="size-2 flex-none rounded-full" :class="toneClasses[item.tone]" aria-hidden="true" />
                            <span class="truncate">{{ item.value }}</span>
                        </dd>
                    </div>
                </dl>
            </section>

            <section
                v-if="lastResult"
                class="mt-5 rounded-lg bg-surface shadow-card"
                :aria-label="t('tools_last_result', { tool: lastResult.tool })"
                data-tools-result
            >
                <div class="flex items-start gap-2.5 px-5 py-3 text-sm">
                    <component
                        :is="lastResult.result.failed ? CircleAlert : CircleCheck"
                        class="mt-0.5 size-4 flex-none"
                        :class="lastResult.result.failed ? 'text-danger' : 'text-success'"
                        aria-hidden="true"
                    />
                    <div class="min-w-0 flex-1">
                        <p class="text-xs text-muted">{{ t('tools_last_result', { tool: lastResult.tool }) }}</p>
                        <p class="mt-0.5 break-words text-ink">{{ lastResult.result.message }}</p>
                    </div>
                    <button
                        type="button"
                        class="-m-1 flex-none cursor-pointer rounded p-1 text-muted transition-colors hover:text-ink"
                        :aria-label="t('close')"
                        @click="lastResult = null"
                    >
                        <X class="size-4" aria-hidden="true" />
                    </button>
                </div>
                <pre
                    v-if="lastResult.result.output"
                    class="max-h-72 overflow-auto border-t border-line-soft bg-raised px-5 py-3 font-mono text-xs whitespace-pre-wrap text-ink"
                    :aria-label="t('tools_output')"
                    >{{ lastResult.result.output }}</pre
                >
            </section>

            <div v-if="groups.length === 0" class="mt-5 rounded-lg bg-surface px-5 py-4 text-sm text-muted shadow-card">{{ t('tools_none') }}</div>

            <section v-for="group in groups" :key="group.label" class="mt-8" data-tools-group>
                <h2 class="text-xs font-medium tracking-wide text-muted uppercase">{{ group.label }}</h2>
                <ul class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <li v-for="tool in group.tools" :key="tool.key" class="flex flex-col rounded-lg bg-surface p-4 shadow-card" :data-tool="tool.key">
                        <div class="flex items-start gap-3">
                            <span
                                class="flex size-8 flex-none items-center justify-center rounded-md"
                                :class="tool.dangerous ? 'bg-danger-soft text-danger' : 'bg-accent-soft text-accent'"
                            >
                                <component :is="icon(tool.icon)" class="size-4" aria-hidden="true" />
                            </span>
                            <div class="min-w-0">
                                <h3 class="text-sm font-medium text-ink">{{ tool.label }}</h3>
                                <p v-if="tool.description" class="mt-1 text-xs break-words text-muted">{{ tool.description }}</p>
                            </div>
                        </div>
                        <div v-if="canRun" class="mt-auto flex justify-end pt-4">
                            <AppButton
                                :variant="tool.dangerous ? 'danger' : 'secondary'"
                                :disabled="running !== null"
                                :aria-label="`${t('tools_run')}: ${tool.label}`"
                                @click="choose(tool)"
                            >
                                <LoaderCircle v-if="running === tool.key" class="size-4 animate-spin motion-reduce:animate-none" aria-hidden="true" />
                                {{ running === tool.key ? t('tools_running') : t('tools_run') }}
                            </AppButton>
                        </div>
                    </li>
                </ul>
            </section>
        </template>

        <ConfirmDialog
            :open="pendingTool !== null"
            :title="t('tools_confirm_title', { tool: pendingTool?.label ?? '' })"
            :confirm-label="t('tools_run')"
            :busy="running !== null"
            :tone="pendingTool?.dangerous ? 'danger' : 'neutral'"
            @confirm="pendingTool && run(pendingTool)"
            @cancel="pendingTool = null"
        >
            {{ pendingTool?.confirm }}
        </ConfirmDialog>
    </div>
</template>
