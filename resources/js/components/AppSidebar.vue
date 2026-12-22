<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    BarChart3,
    ClipboardCheck,
    FileQuestion,
    FileText,
    History,
    LayoutGrid,
    Mail,
    Megaphone,
    Settings,
    Users,
} from 'lucide-vue-next';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import type { NavItem } from '@/types';

// Le menu dépend du rôle : chacun ne voit que ce à quoi il a droit (les droits sont revérifiés côté serveur).
const can = computed(
    () =>
        ((usePage().props.auth as any)?.user?.can ?? {}) as Record<
            string,
            boolean
        >,
);

const items = computed<NavItem[]>(() => {
    const list: NavItem[] = [
        {
            title: 'Tableau de bord',
            href: '/interne/tableau-de-bord',
            icon: LayoutGrid,
        },
    ];

    if (can.value.requests) {
        list.push({
            title: 'Demandes de recrutement',
            href: '/interne/demandes',
            icon: FileText,
        });
    }

    if (can.value.hr) {
        list.push({
            title: 'Avis de recrutement',
            href: '/interne/avis',
            icon: Megaphone,
        });
    }

    if (can.value.committee) {
        list.push({
            title: 'Mes évaluations',
            href: '/interne/evaluations',
            icon: ClipboardCheck,
        });
    }

    if (can.value.hr) {
        list.push({
            title: 'Banque de questions QCM',
            href: '/interne/qcm-questions',
            icon: FileQuestion,
        });
        list.push({
            title: 'Pilotage',
            href: '/interne/pilotage',
            icon: BarChart3,
        });
    }

    if (can.value.admin) {
        list.push({
            title: 'Utilisateurs',
            href: '/interne/admin/utilisateurs',
            icon: Users,
        });
        list.push({
            title: "Modèles d'e-mails",
            href: '/interne/admin/gabarits',
            icon: Mail,
        });
        list.push({
            title: 'Paramètres',
            href: '/interne/admin/parametres',
            icon: Settings,
        });
    }

    if (can.value.audit) {
        list.push({
            title: "Journal d'audit",
            href: '/interne/admin/audit',
            icon: History,
        });
    }

    return list;
});
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link href="/interne/tableau-de-bord"><AppLogo /></Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>
        <SidebarContent>
            <NavMain :items="items" />
        </SidebarContent>
        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
