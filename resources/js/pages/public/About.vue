<script setup lang="ts">
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';

interface Package {
    name: string;
    kind: 'font' | 'js' | 'php';
    license: string;
    url: string | null;
}

const props = defineProps<{ version: { number: string; revision: string | null } | null; sourceUrl: string; packages: Package[] }>();

const credits = [
    { name: 'Inter', url: 'https://rsms.me/inter/', text: 'die Schrift von Rasmus Andersson und dem Inter-Projekt' },
    { name: 'Bricolage Grotesque', url: 'https://github.com/ateliertriay/bricolage', text: 'die Schrift der großen Titel von Mathieu Triay' },
    { name: 'Lucide', url: 'https://lucide.dev', text: 'die Symbole' },
    { name: 'Laravel', url: 'https://laravel.com', text: 'das Fundament auf dem Server' },
    { name: 'Vue und Inertia', url: 'https://vuejs.org', text: 'die Oberfläche' },
    { name: 'Tailwind CSS und Radix Vue', url: 'https://tailwindcss.com', text: 'die Gestaltung' },
    { name: 'FullCalendar', url: 'https://fullcalendar.io', text: 'der Belegungsplan' },
    { name: 'OpenHolidays', url: 'https://www.openholidaysapi.org', text: 'die Feiertage und Schulferien' },
    { name: 'feiertage-api.de und Yasumi', url: 'https://feiertage-api.de', text: 'weitere Quellen für Feiertage' },
];

const groups = computed(() =>
    [
        { title: 'Schrift', items: props.packages.filter((p) => p.kind === 'font') },
        { title: 'Oberfläche', items: props.packages.filter((p) => p.kind === 'js') },
        { title: 'Server', items: props.packages.filter((p) => p.kind === 'php') },
    ].filter((g) => g.items.length),
);
</script>

<template>
    <Head title="Über Raumteiler" />
    <PublicLayout>
        <div class="mx-auto max-w-3xl space-y-6">
            <div class="space-y-1">
                <h1 class="text-2xl font-semibold tracking-tight">Über Raumteiler</h1>
                <p class="text-muted-foreground">Raumteiler hilft Vereinen und Hausgemeinschaften, ihre Räume gemeinsam zu nutzen.</p>
                <p v-if="version" class="text-sm text-muted-foreground">
                    Version {{ version.number }}<template v-if="version.revision"> ({{ version.revision }})</template>
                </p>
                <p class="text-sm text-muted-foreground">
                    Raumteiler ist freie Software unter der
                    <a href="https://www.gnu.org/licenses/agpl-3.0.html" target="_blank" rel="noopener" class="text-primary hover:underline"
                        >GNU Affero General Public License</a
                    >
                    (Version 3 oder neuer), ohne jede Gewährleistung. Du kannst dir den
                    <a :href="sourceUrl" target="_blank" rel="noopener" class="text-primary hover:underline">Quellcode</a>
                    ansehen, ihn verändern und weitergeben.
                </p>
            </div>

            <Card>
                <CardHeader>
                    <CardTitle class="text-lg">Danke</CardTitle>
                    <CardDescription>Raumteiler baut auf der Arbeit vieler freier Projekte auf. Besonderer Dank gilt:</CardDescription>
                </CardHeader>
                <CardContent>
                    <ul class="grid gap-2 text-sm">
                        <li v-for="c in credits" :key="c.name">
                            <a :href="c.url" target="_blank" rel="noopener" class="font-medium text-primary hover:underline">{{ c.name }}</a>
                            <span class="text-muted-foreground"> – {{ c.text }}</span>
                        </li>
                    </ul>
                </CardContent>
            </Card>

            <Card v-if="groups.length">
                <CardHeader>
                    <CardTitle class="text-lg">Lizenzen</CardTitle>
                    <CardDescription>
                        Diese Pakete stecken in Raumteiler. Die Urheber und die vollständigen Texte findest du unter
                        <a :href="route('about.licenses')" class="text-primary hover:underline">alle Lizenztexte</a>.
                    </CardDescription>
                </CardHeader>
                <CardContent class="grid gap-3">
                    <details v-for="g in groups" :key="g.title" :open="g.items.length < 5" class="rounded-md border px-3 py-2 text-sm">
                        <summary class="cursor-pointer font-medium">
                            {{ g.title }} <span class="font-normal text-muted-foreground">({{ g.items.length }})</span>
                        </summary>
                        <ul class="mt-2 divide-y">
                            <li v-for="p in g.items" :key="p.name" class="flex items-baseline justify-between gap-4 py-1.5">
                                <a v-if="p.url" :href="p.url" target="_blank" rel="noopener" class="min-w-0 break-words hover:underline">{{
                                    p.name
                                }}</a>
                                <span v-else class="min-w-0 break-words">{{ p.name }}</span>
                                <span class="shrink-0 text-xs text-muted-foreground">{{ p.license }}</span>
                            </li>
                        </ul>
                    </details>
                </CardContent>
            </Card>
        </div>
    </PublicLayout>
</template>
