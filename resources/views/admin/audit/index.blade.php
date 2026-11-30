{{-- The install's audit log (Admin\AuditLogController): sign-ins, users and settings, and every workspace's changes --}}
<x-layout-app :title="__('Audit log')" :subtitle="__('Sign-ins, settings and every change, with who made them and when.')">
    <x-audit.table :entries="$entries" :has-entries="$hasEntries" :categories="$categories" :workspace-options="$workspaceOptions" :show-workspace="$multiple" />
</x-layout-app>
