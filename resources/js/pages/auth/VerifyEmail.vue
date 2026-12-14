<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import Button from '@/components/Button.vue';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

defineOptions({
    layout: {
        title: 'Verifica tu Correo',
        description:
            'Te enviamos un enlace de verificación. Ábrelo para activar tu cuenta.',
    },
});

defineProps<{ status?: string }>();
</script>

<template>
    <Head title="Verificar Correo" />

    <p
        v-if="status === 'verification-link-sent'"
        class="mb-5 rounded-md bg-light-success px-4 py-3 font-medium text-success-ink"
        role="status"
    >
        Te enviamos un nuevo enlace a tu correo.
    </p>

    <Form v-bind="send.form()" v-slot="{ processing }" class="grid gap-3">
        <Button size="lg" block :loading="processing"> Reenviar Enlace </Button>
        <Button variant="text" :href="logout()" method="post" as="button" block>
            Cerrar Sesión
        </Button>
    </Form>
</template>
