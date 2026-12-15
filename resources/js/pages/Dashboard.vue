<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';
import {
    AlertTriangle,
    Inbox,
    MessagesSquare,
    ShieldCheck,
    UserRound,
    UsersRound,
} from '@lucide/vue';
import { useNow } from '@vueuse/core';
import type { Component } from 'vue';
import { computed } from 'vue';
import {
    InstagramIcon,
    MessengerIcon,
    WhatsAppIcon,
} from '@/components/BrandIcons';
import Card from '@/components/Card.vue';
import PageHeader from '@/components/PageHeader.vue';
import { show as integration } from '@/routes/integrations';
import { edit as profileEdit } from '@/routes/profile';
import { edit as securityEdit } from '@/routes/security';
import { index as usersIndex } from '@/routes/users';

const props = defineProps<{
    stats: {
        channels: number | null;
        eventsToday: number | null;
        failedToday: number | null;
        users: number | null;
    };
}>();

const page = usePage();
const can = computed(() => page.props.auth.can);
const firstName = computed(() => page.props.auth.user.name.split(' ')[0]);

const now = useNow({ interval: 30_000 });
const time = computed(() =>
    new Intl.DateTimeFormat('es-EC', {
        hour: '2-digit',
        minute: '2-digit',
    }).format(now.value),
);
const date = computed(() =>
    new Intl.DateTimeFormat('es-EC', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    }).format(now.value),
);

// Los accesos directos son el único lugar con los 6 colores de categoría.
const shortcuts = computed(
    () =>
        [
            can.value['whatsapp.view'] && {
                label: 'WhatsApp',
                href: integration('whatsapp'),
                icon: WhatsAppIcon,
                tone: 'bg-green-50 text-green-700',
            },
            can.value['messenger.view'] && {
                label: 'Messenger',
                href: integration('messenger'),
                icon: MessengerIcon,
                tone: 'bg-primary-50 text-primary-500',
            },
            can.value['instagram.view'] && {
                label: 'Instagram',
                href: integration('instagram'),
                icon: InstagramIcon,
                tone: 'bg-purple-50 text-purple-600',
            },
            can.value['users.view'] && {
                label: 'Usuarios',
                href: usersIndex(),
                icon: UsersRound,
                tone: 'bg-orange-50 text-orange-600',
            },
            {
                label: 'Mi Perfil',
                href: profileEdit(),
                icon: UserRound,
                tone: 'bg-sky-50 text-sky-700',
            },
            {
                label: 'Seguridad',
                href: securityEdit(),
                icon: ShieldCheck,
                tone: 'bg-gray-100 text-gray-600',
            },
        ].filter(Boolean) as {
            label: string;
            href: ReturnType<typeof profileEdit>;
            icon: Component;
            tone: string;
        }[],
);

const tiles = computed(
    () =>
        [
            {
                label: 'Canales conectados',
                value: props.stats.channels,
                icon: MessagesSquare,
            },
            {
                label: 'Eventos de Meta hoy',
                value: props.stats.eventsToday,
                icon: Inbox,
            },
            {
                label: 'Eventos con error hoy',
                value: props.stats.failedToday,
                icon: AlertTriangle,
                alert: true,
            },
            {
                label: 'Usuarios',
                value: props.stats.users,
                icon: UsersRound,
            },
        ].filter((t) => t.value !== null) as {
            label: string;
            value: number;
            icon: LucideIcon;
            alert?: boolean;
        }[],
);
</script>

<template>
    <PageHeader
        :title="`Hola, ${firstName}`"
        description="Bienvenido ¡Tu crecimiento comienza aquí!"
    >
        <div class="text-right">
            <p class="text-3xl leading-none font-bold tabular-nums">
                {{ time }}
            </p>
            <p class="mt-1 text-[13px] text-ink-soft first-letter:uppercase">
                {{ date }}
            </p>
        </div>
    </PageHeader>

    <div
        v-if="tiles.length"
        class="mb-5 grid gap-5 sm:grid-cols-2 xl:grid-cols-4"
    >
        <div
            v-for="tile in tiles"
            :key="tile.label"
            class="flex items-center gap-4 rounded-md bg-white p-5 shadow-card"
        >
            <span
                :class="[
                    'flex size-12 shrink-0 items-center justify-center rounded-full',
                    tile.alert && tile.value > 0
                        ? 'bg-light-error text-error-ink'
                        : 'bg-surface-selected text-primary-500',
                ]"
            >
                <component :is="tile.icon" class="size-6" aria-hidden="true" />
            </span>
            <div>
                <p class="text-2xl font-semibold tabular-nums">
                    {{ tile.value }}
                </p>
                <p class="text-[13px] text-ink-soft">{{ tile.label }}</p>
            </div>
        </div>
    </div>

    <Card title="Accesos directos">
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
            <Link
                v-for="s in shortcuts"
                :key="s.label"
                :href="s.href"
                class="flex flex-col items-center gap-3 rounded-md border p-5 text-center font-medium transition-shadow duration-300 hover:shadow-hover"
            >
                <span
                    :class="[
                        'flex size-12 items-center justify-center rounded-full',
                        s.tone,
                    ]"
                >
                    <component :is="s.icon" class="size-6" aria-hidden="true" />
                </span>
                {{ s.label }}
            </Link>
        </div>
        <p
            v-if="shortcuts.length <= 2"
            class="mt-5 rounded-md bg-light-info px-4 py-3 text-ink"
        >
            Tu cuenta está lista. Si necesitas acceso a otros módulos, pídeselo
            a un administrador.
        </p>
    </Card>
</template>
