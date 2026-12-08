<script setup>
    import ApiTokensShell from '../../Components/ApiTokens/ApiTokensShell.vue';
    import AuthenticatedLayout from '../../Layouts/AuthenticatedLayout.vue';
    import { router } from '@inertiajs/vue3';

    defineOptions({ layout: AuthenticatedLayout });

    defineProps({
        apps: {
            type: Array,
            required: true,
        },
        endpoint: {
            type: String,
            required: true,
        },
    });

    let formatDate = (value) => {
        return value.replace('T', ' ').replace(/\.\d+Z$/, ' UTC').replace(/Z$/, ' UTC');
    };

    let disconnect = (app) => {
        if (!window.confirm(`Disconnect "${app.name}"? It will lose access right away.`)) {
            return;
        }

        router.delete(`/api-tokens/connected-apps/${app.client_id}`);
    };
</script>

<template>
    <ApiTokensShell active-tab="connected-apps">
        <div class="space-y-8">
            <section class="space-y-3">
                <h2 class="text-lg font-semibold">Connected apps</h2>
                <p class="text-sm text-neutral-600">
                    Apps you approved through OAuth, such as Claude using the
                    spending MCP server. They can read your spending stats until
                    you disconnect them.
                </p>
                <p v-if="apps.length === 0" class="text-sm text-neutral-600">
                    No connected apps.
                </p>
                <ul v-else class="divide-y rounded border">
                    <li
                        v-for="app in apps"
                        :key="app.client_id"
                        class="flex flex-wrap items-center justify-between gap-3 px-4 py-3"
                    >
                        <div>
                            <p class="font-medium">{{ app.name }}</p>
                            <p class="text-sm text-neutral-600">
                                connected {{ formatDate(app.connected_at) }}
                                · last approved {{ formatDate(app.last_authorized_at) }}
                            </p>
                        </div>
                        <button
                            type="button"
                            class="btn rounded border px-3 text-sm hover:bg-brand-wash"
                            @click="disconnect(app)"
                        >
                            Disconnect
                        </button>
                    </li>
                </ul>
            </section>

            <section class="space-y-3">
                <h2 class="text-lg font-semibold">Connect an MCP client</h2>
                <p class="text-sm text-neutral-600">
                    Add this URL as a remote MCP server. The client will send you
                    here to sign in and approve it; no token to paste.
                </p>
                <pre
                    class="overflow-x-auto rounded border bg-white px-4 py-3 text-sm"
                >{{ endpoint }}</pre>
            </section>
        </div>
    </ApiTokensShell>
</template>
