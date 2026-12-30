<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Card } from '@/components/ui/card';
import AppLayout from '@/layouts/AppLayout.vue';
import { fmtDateTime } from '@/lib/format';
import { Head, Link } from '@inertiajs/vue3';
import { ChevronRight, Mail } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{
    templates: {
        key: string;
        label: string;
        group: string;
        description: string;
        subject: string;
        customized: boolean;
        updated_at: string | null;
        editor: string | null;
    }[];
}>();

const groups = computed(() => {
    const map = new Map<string, typeof props.templates>();
    for (const t of props.templates) map.set(t.group, [...(map.get(t.group) ?? []), t]);
    return [...map.entries()];
});
</script>

<template>
    <Head title="E-Mail-Vorlagen" />
    <AppLayout :breadcrumbs="[{ title: 'E-Mail-Vorlagen', href: '/admin/mail-vorlagen' }]">
        <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
            <PageHeader
                title="E-Mail-Vorlagen"
                description="Texte aller E-Mails, die Raumteiler verschickt. Dynamische Inhalte wie Namen oder Termine werden über Platzhalter eingefügt."
            />

            <section v-for="[group, items] in groups" :key="group" class="space-y-2">
                <h2 class="text-sm font-semibold text-muted-foreground">An {{ group }}</h2>
                <Card>
                    <ul class="divide-y">
                        <li v-for="t in items" :key="t.key">
                            <Link :href="route('admin.mail-templates.edit', t.key)" class="flex items-center gap-4 p-4 hover:bg-accent/50">
                                <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary"
                                    ><Mail class="size-4"
                                /></span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-medium">{{ t.label }}</span>
                                        <Badge v-if="t.customized" variant="default">angepasst</Badge>
                                    </div>
                                    <p class="truncate text-sm text-muted-foreground">Betreff: {{ t.subject }}</p>
                                    <p class="text-xs text-muted-foreground">
                                        {{ t.description }}
                                        <template v-if="t.customized && t.updated_at">
                                            · zuletzt geändert {{ fmtDateTime(t.updated_at) }}<template v-if="t.editor"> von {{ t.editor }}</template>
                                        </template>
                                    </p>
                                </div>
                                <ChevronRight class="size-5 shrink-0 text-muted-foreground" />
                            </Link>
                        </li>
                    </ul>
                </Card>
            </section>
        </div>
    </AppLayout>
</template>
