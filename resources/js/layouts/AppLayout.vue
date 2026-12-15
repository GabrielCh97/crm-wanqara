<script setup lang="ts">
import type { InertiaLinkProps } from '@inertiajs/vue3';
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    ChevronDown,
    KeyRound,
    LayoutGrid,
    LogOut,
    Menu,
    MessagesSquare,
    ShieldCheck,
    SquareKanban,
    UserRound,
    UsersRound,
    X,
} from '@lucide/vue';
import { onClickOutside } from '@vueuse/core';
import type { Component } from 'vue';
import { computed, ref, useTemplateRef } from 'vue';
import { Toaster } from 'vue-sonner';
import {
    InstagramIcon,
    MessengerIcon,
    TikTokIcon,
    WhatsAppIcon,
} from '@/components/BrandIcons';
import { initials, roleLabels } from '@/lib/ui';
import { dashboard, logout } from '@/routes';
import { index as chatIndex } from '@/routes/chat';
import { show as integration } from '@/routes/integrations';
import {
    index as pipelinesIndex,
    show as pipelineShow,
} from '@/routes/pipelines';
import { edit as profileEdit } from '@/routes/profile';
import { index as rolesIndex } from '@/routes/roles';
import { edit as securityEdit } from '@/routes/security';
import { index as usersIndex } from '@/routes/users';
import type { Permission } from '@/types';

type NavItem = {
    label: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon: Component;
    can?: Permission;
};

const page = usePage();
const user = computed(() => page.props.auth.user);
const role = computed(
    () => roleLabels[page.props.auth.roles[0] ?? ''] ?? 'Sin rol',
);

const sections: { header: string; items: NavItem[] }[] = [
    {
        header: 'Principal',
        items: [{ label: 'Inicio', href: dashboard(), icon: LayoutGrid }],
    },
    {
        header: 'Ventas',
        items: [
            {
                label: 'Chat',
                href: chatIndex(),
                icon: MessagesSquare,
                can: 'leads.view',
            },
        ],
    },
    {
        header: 'Pipelines',
        items: [
            {
                label: 'Pipelines',
                href: pipelinesIndex(),
                icon: SquareKanban,
                can: 'leads.view',
            },
        ],
    },
    {
        header: 'Integraciones',
        items: [
            {
                label: 'WhatsApp',
                href: integration('whatsapp'),
                icon: WhatsAppIcon,
                can: 'whatsapp.view',
            },
            {
                label: 'Messenger',
                href: integration('messenger'),
                icon: MessengerIcon,
                can: 'messenger.view',
            },
            {
                label: 'Instagram',
                href: integration('instagram'),
                icon: InstagramIcon,
                can: 'instagram.view',
            },
            {
                label: 'TikTok',
                href: integration('tiktok'),
                icon: TikTokIcon,
                can: 'tiktok.view',
            },
        ],
    },
    {
        header: 'Personas',
        items: [
            {
                label: 'Usuarios',
                href: usersIndex(),
                icon: UsersRound,
                can: 'users.view',
            },
            {
                label: 'Roles y Permisos',
                href: rolesIndex(),
                icon: KeyRound,
                can: 'roles.view',
            },
        ],
    },
    {
        header: 'Ajustes',
        items: [
            { label: 'Mi Perfil', href: profileEdit(), icon: UserRound },
            { label: 'Seguridad', href: securityEdit(), icon: ShieldCheck },
        ],
    },
];

// Oculta lo que el usuario no puede abrir y las secciones vacías.
// Un enlace por pipeline visible; sin ninguno queda "Pipelines" (muestra el aviso vacío).
const pipelineItems = computed<NavItem[]>(() => {
    const pipelines = page.props.pipelines as { id: number; name: string }[];

    return pipelines.length
        ? pipelines.map((p) => ({
              label: p.name,
              href: pipelineShow(p.id),
              icon: SquareKanban,
          }))
        : sections[2].items;
});

const visibleSections = computed(() =>
    sections
        .map((s) => ({
            ...s,
            items: (s.header === 'Pipelines'
                ? pipelineItems.value
                : s.items
            ).filter((i) => !i.can || page.props.auth.can[i.can]),
        }))
        .filter((s) => s.items.length),
);

const urlOf = (href: NavItem['href']) =>
    typeof href === 'string' ? href : href.url;
const isActive = (href: NavItem['href']) =>
    page.url === urlOf(href) || page.url.startsWith(`${urlOf(href)}/`);

const drawerOpen = ref(false);
router.on('navigate', () => (drawerOpen.value = false));

const menuOpen = ref(false);
const menu = useTemplateRef('menu');
onClickOutside(menu, () => (menuOpen.value = false));
</script>

<template>
    <a
        href="#main"
        class="sr-only z-50 rounded-md bg-white px-4 py-2 focus:not-sr-only focus:fixed focus:top-2 focus:left-2"
        >Saltar al contenido</a
    >

    <div
        v-if="drawerOpen"
        class="fixed inset-0 z-30 bg-gray-900/45 lg:hidden"
        aria-hidden="true"
        @click="drawerOpen = false"
    />

    <aside
        :class="[
            'fixed inset-y-0 left-0 z-40 flex w-64 flex-col border-r bg-white transition-transform duration-200 lg:translate-x-0',
            drawerOpen ? 'translate-x-0' : '-translate-x-full',
        ]"
        aria-label="Navegación principal"
    >
        <div class="flex h-16 shrink-0 items-center justify-between px-5">
            <Link :href="dashboard()" aria-label="Wanqara, ir al inicio">
                <img
                    src="/images/wanqara-logo.svg"
                    alt=""
                    class="h-[26px] w-auto"
                />
            </Link>
            <button
                type="button"
                class="flex size-10 items-center justify-center rounded-md text-ink-muted hover:bg-surface-hover lg:hidden"
                aria-label="Cerrar menú"
                @click="drawerOpen = false"
            >
                <X class="size-5" aria-hidden="true" />
            </button>
        </div>

        <nav class="flex-1 overflow-y-auto px-3 pb-6">
            <div v-for="section in visibleSections" :key="section.header">
                <p
                    class="px-3 pt-4 pb-1.5 text-[11px] font-bold text-ink-soft uppercase"
                >
                    {{ section.header }}
                </p>
                <Link
                    v-for="item in section.items"
                    :key="item.label"
                    :href="item.href"
                    :aria-current="isActive(item.href) ? 'page' : undefined"
                    :class="[
                        'flex min-h-10 items-center gap-3 rounded-md px-3 py-2 transition-colors',
                        isActive(item.href)
                            ? 'bg-surface-selected font-medium text-primary-500'
                            : 'text-ink-soft hover:bg-surface-hover hover:text-ink',
                    ]"
                >
                    <component
                        :is="item.icon"
                        class="size-5 shrink-0"
                        aria-hidden="true"
                    />
                    <span class="leading-tight">{{ item.label }}</span>
                </Link>
            </div>
        </nav>
    </aside>

    <div class="flex min-h-svh flex-col lg:pl-64">
        <header
            class="sticky top-0 z-20 flex h-16 shrink-0 items-center gap-3 border-b bg-white px-4 sm:px-6"
        >
            <button
                type="button"
                class="flex size-10 items-center justify-center rounded-md text-ink-soft hover:bg-surface-hover lg:hidden"
                aria-label="Abrir menú"
                :aria-expanded="drawerOpen"
                @click="drawerOpen = true"
            >
                <Menu class="size-5" aria-hidden="true" />
            </button>

            <div ref="menu" class="relative ml-auto">
                <button
                    type="button"
                    class="flex items-center gap-2.5 rounded-md py-1.5 pr-2 pl-1.5 hover:bg-surface-hover"
                    :aria-expanded="menuOpen"
                    aria-haspopup="menu"
                    @click="menuOpen = !menuOpen"
                    @keydown.esc="menuOpen = false"
                >
                    <span
                        class="flex size-[34px] items-center justify-center rounded-full bg-primary-500 text-xs font-semibold text-white"
                        aria-hidden="true"
                        >{{ initials(user.name) }}</span
                    >
                    <span class="hidden text-left leading-tight sm:block">
                        <span class="block text-[13px] font-semibold">{{
                            user.name
                        }}</span>
                        <span class="block text-xs text-ink-soft">{{
                            role
                        }}</span>
                    </span>
                    <ChevronDown
                        class="size-4 text-ink-muted"
                        aria-hidden="true"
                    />
                </button>

                <div
                    v-if="menuOpen"
                    role="menu"
                    class="absolute right-0 mt-2 w-60 rounded-md bg-white p-1.5 shadow-card"
                    @keydown.esc="menuOpen = false"
                >
                    <div class="px-3 py-2 sm:hidden">
                        <p class="font-semibold">{{ user.name }}</p>
                        <p class="text-xs text-ink-soft">{{ role }}</p>
                    </div>
                    <Link
                        :href="profileEdit()"
                        role="menuitem"
                        class="flex h-10 items-center gap-3 rounded-md px-3 hover:bg-surface-hover"
                        @click="menuOpen = false"
                    >
                        <UserRound class="size-[18px] text-ink-muted" />
                        Mi Perfil
                    </Link>
                    <Link
                        :href="securityEdit()"
                        role="menuitem"
                        class="flex h-10 items-center gap-3 rounded-md px-3 hover:bg-surface-hover"
                        @click="menuOpen = false"
                    >
                        <ShieldCheck class="size-[18px] text-ink-muted" />
                        Seguridad
                    </Link>
                    <hr class="my-1.5" />
                    <Link
                        :href="logout()"
                        as="button"
                        role="menuitem"
                        class="flex h-10 w-full items-center gap-3 rounded-md px-3 text-error-ink hover:bg-light-error"
                    >
                        <LogOut class="size-[18px]" />
                        Cerrar Sesión
                    </Link>
                </div>
            </div>
        </header>

        <main id="main" tabindex="-1" class="flex-1 p-4 outline-none sm:p-6">
            <div class="mx-auto max-w-[1360px]">
                <slot />
            </div>
        </main>
    </div>
    <Toaster position="top-right" rich-colors />
</template>
