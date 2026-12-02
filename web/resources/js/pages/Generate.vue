<script setup lang="ts">
import { Head, useForm, useHttp } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import GenerationController from '@/actions/App/Http/Controllers/GenerationController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';

type Estimate = { min: string; max: string };

const props = defineProps<{
    sizes: string[];
    qualities: string[];
    maxReferenceImages: number;
    maxPromptCharacters: number;
    status: string | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Generate',
                href: GenerationController.create(),
            },
        ],
    },
});

const generateForm = useForm({
    prompt: '',
    size: props.sizes[0] ?? '',
    quality: props.qualities[0] ?? '',
});

// Reference URLs live apart from the form so the list can grow and shrink freely.
type UrlRow = { id: number; value: string };
let nextRowId = 0;
const referenceImages = ref<UrlRow[]>([]);

generateForm.transform((data) => ({
    ...data,
    reference_images: filledUrls.value,
}));

const serverErrors = computed<Record<string, string | undefined>>(
    () => generateForm.errors,
);

const filledUrls = computed(() =>
    referenceImages.value
        .map((row) => row.value)
        .filter((url) => url.trim() !== ''),
);

const pricingError = computed(() => serverErrors.value['pricing']);

// Server errors for the URL list ("reference_images" or "reference_images.N"): show the first.
const urlError = computed(() => {
    const errors = serverErrors.value;
    const key = Object.keys(errors).find((name) =>
        name.startsWith('reference_images'),
    );

    return key === undefined ? undefined : errors[key];
});

const promptLength = computed(() => [...generateForm.prompt].length);
const filledUrlCount = computed(() => filledUrls.value.length);

// The estimate is always the server's answer, shown as the exact strings it sent.
const estimate = ref<Estimate | null>(null);
const estimateMessage = ref<string>('Calculating…');
const estimateHttp = useHttp<
    {
        prompt: string;
        size: string;
        quality: string;
        reference_image_count: number;
    },
    Estimate
>({
    prompt: '',
    size: '',
    quality: '',
    reference_image_count: 0,
});

let latestRequest = 0;
let timer: ReturnType<typeof setTimeout> | undefined;

function readMessage(body: unknown): string {
    const fallback = 'The price is not available right now.';

    try {
        const parsed = typeof body === 'string' ? JSON.parse(body) : body;

        if (
            parsed !== null &&
            typeof parsed === 'object' &&
            'message' in parsed &&
            typeof parsed.message === 'string'
        ) {
            return parsed.message;
        }
    } catch {
        return fallback;
    }

    return fallback;
}

function requestEstimate(): void {
    const requestId = ++latestRequest;

    estimateHttp.prompt = generateForm.prompt;
    estimateHttp.size = generateForm.size;
    estimateHttp.quality = generateForm.quality;
    estimateHttp.reference_image_count = filledUrlCount.value;

    estimateHttp
        .post(GenerationController.estimate.url(), {
            onSuccess: (response) => {
                if (requestId === latestRequest) {
                    estimate.value = response;
                }
            },
            onHttpException: (response) => {
                if (requestId === latestRequest) {
                    estimateMessage.value = readMessage(response.data);
                }

                return false;
            },
            onError: () => {
                if (requestId === latestRequest) {
                    estimateMessage.value =
                        'Check the form: the price cannot be calculated yet.';
                }
            },
            onNetworkError: () => {
                if (requestId === latestRequest) {
                    estimateMessage.value =
                        'The price is not available right now.';
                }

                return false;
            },
        })
        .catch(() => undefined);
}

watch(
    () => [
        generateForm.prompt,
        generateForm.size,
        generateForm.quality,
        filledUrlCount.value,
    ],
    () => {
        // Never show an old number while a new one is on its way.
        estimate.value = null;
        estimateMessage.value = 'Calculating…';
        clearTimeout(timer);
        timer = setTimeout(requestEstimate, 300);
    },
    { immediate: true },
);

onBeforeUnmount(() => {
    clearTimeout(timer);
    latestRequest++;
});

function addUrl(): void {
    if (referenceImages.value.length < props.maxReferenceImages) {
        referenceImages.value.push({ id: nextRowId++, value: '' });
    }
}

function removeUrl(id: number): void {
    referenceImages.value = referenceImages.value.filter(
        (row) => row.id !== id,
    );
}

function submit(): void {
    generateForm.post(GenerationController.store.url(), {
        onSuccess: () => {
            generateForm.reset();
            referenceImages.value = [];
        },
    });
}

const selectClass =
    'border-input bg-background h-9 w-full rounded-md border px-3 text-sm shadow-xs';
</script>

<template>
    <Head title="Generate" />

    <div class="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
        <h1 class="text-xl font-semibold">Generate an image</h1>

        <p
            v-if="status"
            class="rounded-md border border-green-600/30 bg-green-600/10 p-3 text-sm"
            data-test="status"
        >
            {{ status }}
        </p>

        <form class="max-w-2xl space-y-6" @submit.prevent="submit">
            <div class="grid gap-2">
                <Label for="prompt">Prompt</Label>
                <textarea
                    id="prompt"
                    v-model="generateForm.prompt"
                    rows="5"
                    class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs"
                    placeholder="Describe the image you want"
                />
                <p class="text-xs text-muted-foreground">
                    {{ promptLength }} / {{ maxPromptCharacters }} characters
                </p>
                <InputError :message="generateForm.errors.prompt" />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div class="grid gap-2">
                    <Label for="size">Size</Label>
                    <select
                        id="size"
                        v-model="generateForm.size"
                        :class="selectClass"
                    >
                        <option v-for="size in sizes" :key="size" :value="size">
                            {{ size }}
                        </option>
                    </select>
                    <InputError :message="generateForm.errors.size" />
                </div>

                <div class="grid gap-2">
                    <Label for="quality">Quality</Label>
                    <select
                        id="quality"
                        v-model="generateForm.quality"
                        :class="selectClass"
                    >
                        <option
                            v-for="quality in qualities"
                            :key="quality"
                            :value="quality"
                        >
                            {{ quality }}
                        </option>
                    </select>
                    <InputError :message="generateForm.errors.quality" />
                </div>
            </div>

            <div class="grid gap-2">
                <Label
                    >Reference image URLs (up to
                    {{ maxReferenceImages }})</Label
                >
                <div
                    v-for="row in referenceImages"
                    :key="row.id"
                    class="flex items-center gap-2"
                >
                    <input
                        v-model="row.value"
                        type="url"
                        :class="selectClass"
                        placeholder="https://example.com/image.png"
                    />
                    <button
                        type="button"
                        class="h-9 rounded-md border px-3 text-sm"
                        @click="removeUrl(row.id)"
                    >
                        Remove
                    </button>
                </div>
                <div>
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="referenceImages.length >= maxReferenceImages"
                        @click="addUrl"
                    >
                        Add URL
                    </Button>
                </div>
                <InputError :message="urlError" />
            </div>

            <p class="text-sm" data-test="estimate">
                <template v-if="estimate">
                    Estimated cost: between <span>$</span>{{ estimate.min }} and
                    <span>$</span>{{ estimate.max }}
                </template>
                <template v-else>{{ estimateMessage }}</template>
            </p>
            <InputError :message="pricingError" />

            <Button type="submit" :disabled="generateForm.processing"
                >Generate</Button
            >
        </form>
    </div>
</template>
