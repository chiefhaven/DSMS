@extends('layouts.backend')

@section('content')
    <div class="bg-body-light">
        <div class="content content-full">
            <div class="d-flex flex-sm-row justify-content-sm-between align-items-sm-center">
                <h1 class="flex-grow-1 fs-3 fw-semibold my-2 my-sm-3">Roles & permissions</h1>
                @can('create roles')
                <x-actions-dropdown>
                    <a class="dropdown-item" href="{{ route('roles.create') }}">
                        <i class="fa fa-plus me-1"></i> Add role
                    </a>
                </x-actions-dropdown>
                @endcan
            </div>
        </div>
    </div>

    <div class="content content-full">
        @if (Session::has('message'))
            <div class="alert alert-info">{{ Session::get('message') }}</div>
        @endif

        <div class="block block-rounded block-bordered">
            <div class="block-content">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped table-vcenter">
                        <thead>
                            <tr>
                                <th class="text-center" style="min-width: 11em;">Actions</th>
                                <th>Role</th>
                                <th class="text-center">Users</th>
                                <th class="text-center">Permissions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($roles as $role)
                                <tr>
                                    <td class="text-center">
                                        <div class="dropdown d-inline-block">
                                            <button class="btn btn-sm btn-primary rounded-pill px-3 text-nowrap" data-bs-toggle="dropdown"><i class="fa fa-angle-down me-1" aria-hidden="true"></i> Actions</button>
                                            <div class="dropdown-menu dropdown-menu-end p-2">
                                                @if ($role->name === 'superAdmin')
                                                    <span class="dropdown-item-text text-muted">Protected role</span>
                                                @else
                                                    @can('edit roles')
                                                    <a class="dropdown-item" href="{{ route('roles.edit', $role) }}">
                                                        <i class="fa fa-pencil me-2"></i> Edit
                                                    </a>
                                                    @endcan
                                                    @can('delete roles')
                                                    <form method="POST" action="{{ route('roles.destroy', $role) }}" data-confirm="Delete role {{ $role->name }}?">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button class="dropdown-item text-danger" type="submit">
                                                            <i class="fa fa-trash me-2"></i> Delete
                                                        </button>
                                                    </form>
                                                    @endcan
                                                @endif
                                            </div>
                                        </div>
                                    </td>
                                    <td class="fw-semibold">{{ $role->name }}</td>
                                    <td class="text-center">{{ $role->users_count }}</td>
                                    <td class="text-center">
                                        {{ $role->name === 'superAdmin' ? 'All' : $role->permissions_count }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    <div id="roles-vue-app" class="d-none"></div>
    <script>
        Vue.createApp({
            setup() {
                const { onMounted, onUnmounted } = Vue;
                let forms = [];

                const handleConfirm = (event) => {
                    event.preventDefault();

                    if (window.confirm(event.currentTarget.dataset.confirm)) {
                        event.currentTarget.submit();
                    }
                };

                onMounted(() => {
                    forms = Array.from(document.querySelectorAll('form[data-confirm]'));
                    forms.forEach((form) => form.addEventListener('submit', handleConfirm));
                });

                onUnmounted(() => {
                    forms.forEach((form) => form.removeEventListener('submit', handleConfirm));
                });

                return () => null;
            },
        }).mount('#roles-vue-app');
    </script>
@endsection
