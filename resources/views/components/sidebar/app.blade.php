{{-- The app menu. Add a section label, then an <x-sidebar.item> per page; wrap role-only sections in @can --}}
<div class="pc-nav-section-label">{{ __('Overview') }}</div>
<x-sidebar.item route="dashboard" icon="grid-2" :label="__('Dashboard')" />

<div class="pc-nav-section-label">{{ __('Workspace') }}</div>
<div class="pc-nav-divider"></div>
<x-sidebar.item route="forms" icon="pen-field" :label="__('Forms')" />
<x-sidebar.item route="spaces" icon="folders" :label="__('Spaces')" />
<x-sidebar.item route="reports" icon="rectangle-history" :label="__('Reports')" />

{{-- Utilities: shared tools forms draw on (flag groups, zones' data sheets) --}}
<div class="pc-nav-section-label">{{ __('Utilities') }}</div>
<div class="pc-nav-divider"></div>
<x-sidebar.item route="flags" icon="bookmark" :label="__('Flags')" />
<x-sidebar.item route="zones" icon="server" :label="__('Zones')" />

{{-- API keys: the workspace's Owner and Admins --}}
@can('viewAny', App\Models\Integration::class)
    <x-sidebar.item route="integrations" icon="code-merge" :label="__('Integrations')" :active="['integrations', 'integrations.*', 'connectors', 'connectors.*']" />
@endcan
{{-- the workspace's audit log: its Owner and Admins (an install admin with one workspace has the fuller one under Administration) --}}
@if (Gate::allows('viewAny', App\Models\AuditLog::class) && ! (Gate::allows('admin') && ! App\Support\Workspaces::multiple()))
    <x-sidebar.item route="audit" icon="clock-rotate-left" :label="__('Audit log')" />
@endif

{{-- Administration: admins only --}}
@can('admin')
    <div class="pc-nav-section-label">{{ __('Administration') }}</div>
    <div class="pc-nav-divider"></div>
    <x-sidebar.item route="admin.users" icon="user-group" :label="__('Users')" />
    <x-sidebar.item route="admin.audit" icon="clock-rotate-left" :label="__('Audit log')" />
    <x-sidebar.item route="admin.settings" icon="gear" :label="__('Settings')" />
@endcan
