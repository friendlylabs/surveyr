{{-- The workspace's audit log (App\AuditLogController), for its Owner and Admins --}}
<x-layout-app :title="__('Audit log')" :subtitle="__('Who changed what, and when.')">
    <x-audit.table :entries="$entries" :has-entries="$hasEntries" :categories="$categories" />
</x-layout-app>
