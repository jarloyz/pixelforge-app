<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, reactive, watch } from 'vue';
import GenerationController from '@/actions/App/Http/Controllers/GenerationController';

type HistoryItem = {
    id: string;
    status: 'queued' | 'processing' | 'succeeded' | 'failed';
    prompt: string;
    size: string;
    quality: string;
    reference_image_count: number;
    estimate_min: string;
    estimate_max: string;
    charge: string | null;
    image_url: string | null;
    image_url_expires_at: string | null;
    error_message: string | null;
    created_at: string | null;
    completed_at: string | null;
};

const props = defineProps<{
    generations: HistoryItem[];
    status: string | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'History',
                href: GenerationController.index(),
            },
        ],
    },
});

const POLL_INTERVAL_MS = 3000;

const statusLabels: Record<HistoryItem['status'], string> = {
    queued: 'Queued',
    processing: 'Processing',
    succeeded: 'Succeeded',
    failed: 'Failed',
};

// Ids whose image failed to load (for example an expired signed URL).
const brokenImages = reactive<Record<string, boolean>>({});

const hasPending = computed(() =>
    props.generations.some(
        (item) => item.status === 'queued' || item.status === 'processing',
    ),
);

// One interval at a time: it runs only while something is pending.
let pollTimer: ReturnType<typeof setInterval> | undefined;

function stopPolling(): void {
    if (pollTimer !== undefined) {
        clearInterval(pollTimer);
        pollTimer = undefined;
    }
}

watch(
    hasPending,
    (pending) => {
        stopPolling();

        if (pending) {
            pollTimer = setInterval(() => {
                router.reload({ only: ['generations'] });
            }, POLL_INTERVAL_MS);
        }
    },
    { immediate: true },
);

onBeforeUnmount(stopPolling);
</script>

<template>
    <Head title="History" />

    <div class="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
        <h1 class="text-xl font-semibold">History</h1>

        <p
            v-if="status"
            class="rounded-md border border-green-600/30 bg-green-600/10 p-3 text-sm"
            data-test="status"
        >
            {{ status }}
        </p>

        <p v-if="generations.length === 0" class="text-sm" data-test="empty">
            You have not generated anything yet.
            <Link
                :href="GenerationController.create()"
                class="underline underline-offset-4"
                >Generate your first image</Link
            >
        </p>

        <ul v-else class="grid max-w-3xl gap-4">
            <li
                v-for="item in generations"
                :key="item.id"
                class="grid gap-2 rounded-xl border p-4"
                data-test="generation"
            >
                <div class="flex items-center justify-between gap-2">
                    <span
                        class="rounded-full border px-2 py-0.5 text-xs font-medium"
                        data-test="badge"
                    >
                        {{ statusLabels[item.status] }}
                    </span>
                    <span class="text-xs text-muted-foreground">
                        {{ item.size }} · {{ item.quality }}
                    </span>
                </div>

                <p class="text-sm">{{ item.prompt }}</p>

                <p class="text-sm text-muted-foreground" data-test="estimate">
                    Estimated: between <span>$</span>{{ item.estimate_min }} and
                    <span>$</span>{{ item.estimate_max }}
                </p>

                <p
                    v-if="item.charge !== null"
                    class="text-sm"
                    data-test="charge"
                >
                    Actual cost: <span>$</span>{{ item.charge }}
                </p>
                <p
                    v-else-if="item.status === 'failed'"
                    class="text-sm"
                    data-test="not-charged"
                >
                    Not charged
                </p>

                <p
                    v-if="item.status === 'failed' && item.error_message"
                    class="text-sm text-red-600"
                    data-test="error"
                >
                    {{ item.error_message }}
                </p>

                <template v-if="item.image_url">
                    <p
                        v-if="brokenImages[item.id]"
                        class="text-sm text-muted-foreground"
                    >
                        Image no longer available
                    </p>
                    <img
                        v-else
                        :src="item.image_url"
                        :alt="item.prompt"
                        loading="lazy"
                        referrerpolicy="no-referrer"
                        class="max-h-96 w-full rounded-md object-contain"
                        @error="brokenImages[item.id] = true"
                    />
                </template>
            </li>
        </ul>
    </div>
</template>
