<script setup lang="ts">
import { Toaster } from 'vue-sonner';

defineProps<{ title?: string; description?: string }>();

const year = new Date().getFullYear();
</script>

<template>
    <div class="flex min-h-svh bg-white">
        <!-- DS: auth is photography (left half, hidden < 1024px). Blue brand gradient shows until the photo is added. -->
        <div
            class="relative hidden flex-1 bg-cover bg-center lg:block"
            style="
                background-image:
                    url('/images/login-banner.jpg'),
                    linear-gradient(135deg, #003cff 0%, #011862 100%);
            "
            aria-hidden="true"
        />

        <div class="flex flex-1 flex-col px-6 py-10 sm:px-16">
            <main class="flex flex-1 items-center justify-center">
                <div class="w-full max-w-[420px]">
                    <img
                        src="/images/wanqara-logo.svg"
                        alt="Wanqara"
                        class="mb-9 h-8 w-auto"
                    />
                    <h1 class="text-2xl font-bold text-ink">{{ title }}</h1>
                    <p v-if="description" class="mt-1.5 mb-6 text-ink-soft">
                        {{ description }}
                    </p>
                    <slot />
                </div>
            </main>
            <footer class="mt-10 text-center text-[13px] text-ink-soft">
                © Wanqara {{ year }}. Todos los derechos reservados.
            </footer>
        </div>
    </div>
    <Toaster position="top-right" rich-colors />
</template>
