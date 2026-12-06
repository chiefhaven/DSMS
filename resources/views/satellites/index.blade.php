@extends('layouts.backend')

@section('content')
<div id="satellites">
    <div class="bg-body-light">
        <div class="content content-full">
            <div class="d-flex flex-sm-row justify-content-sm-between align-items-sm-center">
                <div class="flex-grow-1">
                    <h1 class="fs-3 fw-semibold my-2 my-sm-3">Satellites</h1>
                    <p class="text-muted mb-0">Manage satellite schools and training locations.</p>
                </div>
                <x-actions-dropdown>
                    <button type="button" class="dropdown-item" @click="openAdd">
                        <i class="fa fa-fw fa-plus me-1" aria-hidden="true"></i> Add satellite
                    </button>
                </x-actions-dropdown>
            </div>
        </div>
    </div>

    <div class="content content-full">
        <div class="block block-rounded block-bordered">
            <div class="block-header block-header-default">
                <h2 class="block-title">School satellites</h2>
            </div>
            <div class="block-content block-content-full">
                <div v-if="pageError" class="alert alert-danger" role="alert">@{{ pageError }}</div>
                <div class="table-responsive">
                    <table class="table table-bordered table-striped table-vcenter mb-0 fs-sm">
                        <thead class="thead-dark">
                            <tr>
                                <th>Name</th>
                                <th>Address</th>
                                <th>Contact</th>
                                <th class="text-center">Classrooms</th>
                                <th class="text-center">Status</th>
                                <th class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-if="satellites.length === 0">
                                <td colspan="6" class="text-center text-muted py-4">No satellites yet.</td>
                            </tr>
                            <tr v-for="satellite in satellites" :key="satellite.id">
                                <td class="fw-semibold">@{{ satellite.name }}</td>
                                <td>@{{ satellite.address || '-' }}</td>
                                <td>
                                    <span class="d-block">@{{ satellite.phone || '-' }}</span>
                                    <span class="d-block text-muted">@{{ satellite.email || '' }}</span>
                                </td>
                                <td class="text-center">@{{ satellite.classrooms_count }}</td>
                                <td class="text-center">
                                    <span class="badge" :class="satellite.is_active ? 'bg-success' : 'bg-secondary'">
                                        @{{ satellite.is_active ? 'Active' : 'Inactive' }}
                                    </span>
                                </td>
                                <td class="text-center text-nowrap">
                                    <div class="dropdown d-inline-block">
                                        <button type="button" class="btn btn-sm btn-primary rounded-pill px-3" data-bs-toggle="dropdown" aria-expanded="false">
                                            Actions
                                        </button>
                                        <div class="dropdown-menu dropdown-menu-end">
                                            <button type="button" class="dropdown-item" @click="openEdit(satellite)">
                                                <i class="fa fa-pencil me-3" aria-hidden="true"></i> Edit
                                            </button>
                                            <button v-if="!satellite.is_protected" type="button" class="dropdown-item text-danger" @click="confirmDelete(satellite)">
                                                <i class="fa fa-trash me-3" aria-hidden="true"></i> Delete
                                            </button>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="modal fade" id="satellite-modal" tabindex="-1" aria-labelledby="satellite-modal-title" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <div class="modal-content">
                    <div class="modal-header bg-primary">
                        <h5 class="modal-title text-white" id="satellite-modal-title">
                            @{{ form.id ? 'Edit satellite' : 'Add satellite' }}
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <form @submit.prevent="save">
                        <div class="modal-body">
                            <div v-if="formError" class="alert alert-danger" role="alert">@{{ formError }}</div>
                            <div class="row g-3">
                                <div class="col-md-12">
                                    <label class="form-label" for="satellite-name">Name</label>
                                    <input id="satellite-name" v-model="form.name" type="text" class="form-control" maxlength="255" required>
                                    <div v-if="formErrors.name" class="text-danger fs-sm">@{{ formErrors.name[0] }}</div>
                                </div>
                                <div class="col-md-12">
                                    <label class="form-label" for="satellite-address">Address</label>
                                    <input id="satellite-address" v-model="form.address" type="text" class="form-control" maxlength="255">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="satellite-phone">Phone</label>
                                    <input id="satellite-phone" v-model="form.phone" type="text" class="form-control" maxlength="255">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="satellite-email">Email</label>
                                    <input id="satellite-email" v-model="form.email" type="email" class="form-control" maxlength="255">
                                    <div v-if="formErrors.email" class="text-danger fs-sm">@{{ formErrors.email[0] }}</div>
                                </div>
                                <div class="col-md-12">
                                    <label class="form-label" for="satellite-description">Description</label>
                                    <textarea id="satellite-description" v-model="form.description" class="form-control" rows="3"></textarea>
                                </div>
                                <div class="col-md-12">
                                    <div class="form-check form-switch">
                                        <input id="satellite-active" v-model="form.is_active" class="form-check-input" type="checkbox">
                                        <label class="form-check-label" for="satellite-active">Active</label>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-alt-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary" :disabled="saving">
                                <span v-if="saving" class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>
                                @{{ form.id ? 'Save changes' : 'Add satellite' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    createApp({
        setup() {
            const satellites = ref(@json($satellites));
            const form = ref({ id: null, name: '', address: '', phone: '', email: '', description: '', is_active: true });
            const formErrors = ref({});
            const formError = ref('');
            const pageError = ref('');
            const saving = ref(false);

            const modal = () => bootstrap.Modal.getOrCreateInstance(document.getElementById('satellite-modal'));
            const emptyForm = () => ({
                id: null, name: '', address: '', phone: '', email: '', description: '', is_active: true
            });

            const openAdd = () => {
                form.value = emptyForm();
                formErrors.value = {};
                formError.value = '';
                modal().show();
            };

            const openEdit = (satellite) => {
                form.value = {
                    id: satellite.id,
                    name: satellite.name,
                    address: satellite.address || '',
                    phone: satellite.phone || '',
                    email: satellite.email || '',
                    description: satellite.description || '',
                    is_active: Boolean(satellite.is_active)
                };
                formErrors.value = {};
                formError.value = '';
                modal().show();
            };

            const save = async () => {
                if (saving.value) return;
                saving.value = true;
                formErrors.value = {};
                formError.value = '';
                try {
                    const payload = {
                        name: form.value.name,
                        address: form.value.address || null,
                        phone: form.value.phone || null,
                        email: form.value.email || null,
                        description: form.value.description || null,
                        is_active: form.value.is_active
                    };
                    const response = form.value.id
                        ? await axios.put(@json(url('/satellites')) + '/' + encodeURIComponent(form.value.id), payload)
                        : await axios.post(@json(route('satellites.store')), payload);
                    const satellite = response.data.satellite;
                    if (form.value.id) {
                        satellites.value = satellites.value.map(item => item.id === satellite.id ? satellite : item);
                    } else {
                        satellites.value.push(satellite);
                    }
                    satellites.value.sort((left, right) => left.name.localeCompare(right.name));
                    modal().hide();
                    Swal.fire({
                        icon: 'success',
                        title: response.data.message,
                        toast: true,
                        timer: 2500,
                        position: 'top-end',
                        showConfirmButton: false
                    });
                } catch (error) {
                    formErrors.value = error.response?.data?.errors || {};
                    formError.value = error.response?.data?.message || 'Unable to save the satellite. Please try again.';
                } finally {
                    saving.value = false;
                }
            };

            const confirmDelete = async (satellite) => {
                const result = await Swal.fire({
                    title: 'Delete satellite?',
                    text: 'The satellite can only be deleted if no classrooms are assigned to it.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#d33',
                    confirmButtonText: 'Delete'
                });
                if (!result.isConfirmed) return;

                pageError.value = '';
                try {
                    const response = await axios.delete(@json(url('/satellites')) + '/' + encodeURIComponent(satellite.id));
                    satellites.value = satellites.value.filter(item => item.id !== satellite.id);
                    Swal.fire({
                        icon: 'success',
                        title: response.data.message,
                        toast: true,
                        timer: 2500,
                        position: 'top-end',
                        showConfirmButton: false
                    });
                } catch (error) {
                    pageError.value = error.response?.data?.message || 'Unable to delete the satellite. Please try again.';
                }
            };

            onMounted(() => {
                axios.defaults.headers.common['X-CSRF-TOKEN'] = document
                    .querySelector('meta[name="csrf-token"]')
                    .getAttribute('content');
            });

            return { satellites, form, formErrors, formError, pageError, saving, openAdd, openEdit, save, confirmDelete };
        }
    }).mount('#satellites');
</script>
@endsection
