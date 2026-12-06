@extends('layouts.backend')

@section('content')
<div id="licence-classes">
    <div class="bg-body-light">
        <div class="content content-full">
            <div class="d-flex flex-sm-row justify-content-sm-between align-items-sm-center">
                <div class="flex-grow-1">
                    <h1 class="fs-3 fw-semibold my-2 my-sm-3">Driving licence classes</h1>
                </div>
                <x-actions-dropdown>
                    <button type="button" class="dropdown-item" @click="openAdd">
                        <i class="fa fa-fw fa-plus me-1" aria-hidden="true"></i> Add licence class
                    </button>
                </x-actions-dropdown>
            </div>
        </div>
    </div>

    <div class="content content-full">
        <div class="block block-rounded block-bordered">
            <div class="block-header block-header-default">
                <h2 class="block-title">Driving licence classes</h2>
            </div>
            <div class="block-content block-content-full">
                <div v-if="pageError" class="alert alert-danger" role="alert">@{{ pageError }}</div>
                <div class="table-responsive">
                    <table class="table table-bordered table-striped table-vcenter mb-0 fs-sm">
                        <thead class="thead-dark">
                            <tr>
                                <th>Class</th>
                                <th>Description</th>
                                <th class="text-center">Courses</th>
                                <th class="text-center">Vehicles</th>
                                <th class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-if="licenceClasses.length === 0">
                                <td colspan="5" class="text-center text-muted py-4">No licence classes yet.</td>
                            </tr>
                            <tr v-for="licenceClass in licenceClasses" :key="licenceClass.id">
                                <td class="fw-semibold">@{{ licenceClass.class }}</td>
                                <td>@{{ licenceClass.description || '-' }}</td>
                                <td class="text-center">@{{ licenceClass.courses_count }}</td>
                                <td class="text-center">@{{ licenceClass.fleets_count }}</td>
                                <td class="text-center text-nowrap">
                                    <div class="dropdown d-inline-block">
                                        <button type="button" class="btn btn-sm btn-primary rounded-pill px-3" data-bs-toggle="dropdown" aria-expanded="false">
                                            Actions
                                        </button>
                                        <div class="dropdown-menu dropdown-menu-end">
                                            <button type="button" class="dropdown-item" @click="openEdit(licenceClass)">
                                                <i class="fa fa-pencil me-3" aria-hidden="true"></i> Edit
                                            </button>
                                            <button v-if="!licenceClass.is_protected" type="button" class="dropdown-item text-danger" @click="confirmDelete(licenceClass)">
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

        <div class="modal fade" id="licence-class-modal" tabindex="-1" aria-labelledby="licence-class-modal-title" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header bg-primary">
                        <h5 class="modal-title text-white" id="licence-class-modal-title">
                            @{{ form.id ? 'Edit licence class' : 'Add licence class' }}
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <form @submit.prevent="save">
                        <div class="modal-body">
                            <div v-if="formError" class="alert alert-danger" role="alert">@{{ formError }}</div>
                            <div class="mb-3">
                                <label class="form-label" for="licence-class-name">Class</label>
                                <input id="licence-class-name" v-model="form.class" type="text" class="form-control" maxlength="255" required>
                                <div v-if="formErrors.class" class="text-danger fs-sm">@{{ formErrors.class[0] }}</div>
                            </div>
                            <div>
                                <label class="form-label" for="licence-class-description">Description <span class="text-muted">(optional)</span></label>
                                <textarea id="licence-class-description" v-model="form.description" class="form-control" maxlength="255" rows="3"></textarea>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-alt-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary" :disabled="saving">
                                <span v-if="saving" class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>
                                @{{ form.id ? 'Save changes' : 'Add licence class' }}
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
            const licenceClasses = ref(@json($licenceClasses));
            const form = ref({ id: null, class: '', description: '' });
            const formErrors = ref({});
            const formError = ref('');
            const pageError = ref('');
            const saving = ref(false);
            const modal = () => bootstrap.Modal.getOrCreateInstance(document.getElementById('licence-class-modal'));

            const openAdd = () => {
                form.value = { id: null, class: '', description: '' };
                formErrors.value = {};
                formError.value = '';
                modal().show();
            };

            const openEdit = (licenceClass) => {
                form.value = {
                    id: licenceClass.id,
                    class: licenceClass.class,
                    description: licenceClass.description || ''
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
                        class: form.value.class,
                        description: form.value.description || null
                    };
                    const response = form.value.id
                        ? await axios.put(@json(url('/driving-license-classes')) + '/' + encodeURIComponent(form.value.id), payload)
                        : await axios.post(@json(route('licence-classes.store')), payload);
                    const licenceClass = response.data.licence_class;
                    if (form.value.id) {
                        licenceClasses.value = licenceClasses.value.map(item => item.id === licenceClass.id ? licenceClass : item);
                    } else {
                        licenceClasses.value.push(licenceClass);
                    }
                    licenceClasses.value.sort((left, right) => left.class.localeCompare(right.class));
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
                    formError.value = error.response?.data?.message || 'Unable to save the licence class. Please try again.';
                } finally {
                    saving.value = false;
                }
            };

            const confirmDelete = async (licenceClass) => {
                const result = await Swal.fire({
                    title: 'Delete licence class?',
                    text: 'This class can only be deleted if it is not assigned to courses, vehicles, or expense types.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#d33',
                    confirmButtonText: 'Delete'
                });
                if (!result.isConfirmed) return;

                pageError.value = '';
                try {
                    const response = await axios.delete(
                        @json(url('/driving-license-classes')) + '/' + encodeURIComponent(licenceClass.id)
                    );
                    licenceClasses.value = licenceClasses.value.filter(item => item.id !== licenceClass.id);
                    Swal.fire({
                        icon: 'success',
                        title: response.data.message,
                        toast: true,
                        timer: 2500,
                        position: 'top-end',
                        showConfirmButton: false
                    });
                } catch (error) {
                    pageError.value = error.response?.data?.message || 'Unable to delete the licence class. Please try again.';
                }
            };

            onMounted(() => {
                axios.defaults.headers.common['X-CSRF-TOKEN'] = document
                    .querySelector('meta[name="csrf-token"]')
                    .getAttribute('content');
            });

            return { licenceClasses, form, formErrors, formError, pageError, saving, openAdd, openEdit, save, confirmDelete };
        }
    }).mount('#licence-classes');
</script>
@endsection
