@extends('layouts.backend')

@section('content')
<div id="training-levels">
    <div class="bg-body-light">
        <div class="content content-full">
            <div class="d-flex flex-sm-row justify-content-sm-between align-items-sm-center">
                <div class="flex-grow-1">
                    <h1 class="fs-3 fw-semibold my-2 my-sm-3">Training levels</h1>
                </div>
                <x-actions-dropdown>
                    <button type="button" class="dropdown-item" @click="openAdd">
                        <i class="fa fa-fw fa-plus me-1" aria-hidden="true"></i> Add training level
                    </button>
                </x-actions-dropdown>
            </div>
        </div>
    </div>

    <div class="content content-full">
        <div class="block block-rounded block-bordered">
            <div class="block-header block-header-default">
                <h2 class="block-title">School training levels</h2>
            </div>
            <div class="block-content block-content-full">
                <div v-if="pageError" class="alert alert-danger" role="alert">@{{ pageError }}</div>
                <div class="table-responsive">
                    <table class="table table-bordered table-striped table-vcenter mb-0 fs-sm">
                        <thead class="thead-dark">
                            <tr>
                                <th>Name</th>
                                <th class="text-center">Students</th>
                                <th class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-if="trainingLevels.length === 0">
                                <td colspan="3" class="text-center text-muted py-4">No training levels yet.</td>
                            </tr>
                            <tr v-for="trainingLevel in trainingLevels" :key="trainingLevel.id">
                                <td class="fw-semibold text-capitalize">
                                    @{{ trainingLevel.name }}
                                    <span v-if="trainingLevel.is_system" class="badge bg-info ms-1">Required</span>
                                </td>
                                <td class="text-center">@{{ trainingLevel.students_count }}</td>
                                <td class="text-center text-nowrap">
                                    <div v-if="trainingLevel.is_system" class="text-muted">System level</div>
                                    <div v-else class="dropdown d-inline-block">
                                        <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 text-nowrap" data-bs-toggle="dropdown" aria-expanded="false">
                                            <i class="fa fa-angle-down me-1" aria-hidden="true"></i> Actions
                                        </button>
                                        <div class="dropdown-menu dropdown-menu-end">
                                            <button type="button" class="dropdown-item" @click="openEdit(trainingLevel)">
                                                <i class="fa fa-pencil me-3" aria-hidden="true"></i> Edit
                                            </button>
                                            <button type="button" class="dropdown-item text-danger" @click="confirmDelete(trainingLevel)">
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

        <div class="modal fade" id="training-level-modal" tabindex="-1" aria-labelledby="training-level-modal-title" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header bg-primary">
                        <h5 class="modal-title text-white" id="training-level-modal-title">
                            @{{ form.id ? 'Edit training level' : 'Add training level' }}
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <form @submit.prevent="save">
                        <div class="modal-body">
                            <div v-if="formError" class="alert alert-danger" role="alert">@{{ formError }}</div>
                            <div>
                                <label class="form-label" for="training-level-name">Name</label>
                                <input id="training-level-name" v-model="form.name" type="text" class="form-control" maxlength="255" required>
                                <div v-if="formErrors.name" class="text-danger fs-sm">@{{ formErrors.name[0] }}</div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-alt-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary" :disabled="saving">
                                <span v-if="saving" class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>
                                @{{ form.id ? 'Save changes' : 'Add training level' }}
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
            const trainingLevels = ref(@json($trainingLevels));
            const form = ref({ id: null, name: '' });
            const formErrors = ref({});
            const formError = ref('');
            const pageError = ref('');
            const saving = ref(false);

            const modal = () => bootstrap.Modal.getOrCreateInstance(
                document.getElementById('training-level-modal')
            );

            const openAdd = () => {
                form.value = { id: null, name: '' };
                formErrors.value = {};
                formError.value = '';
                modal().show();
            };

            const openEdit = (trainingLevel) => {
                form.value = { id: trainingLevel.id, name: trainingLevel.name };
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
                    const response = form.value.id
                        ? await axios.put(@json(url('/training-levels')) + '/' + encodeURIComponent(form.value.id), { name: form.value.name })
                        : await axios.post(@json(route('training-levels.store')), { name: form.value.name });
                    const trainingLevel = response.data.training_level;
                    if (form.value.id) {
                        trainingLevels.value = trainingLevels.value.map(item => item.id === trainingLevel.id ? trainingLevel : item);
                    } else {
                        trainingLevels.value.push(trainingLevel);
                    }
                    trainingLevels.value.sort((left, right) => left.name.localeCompare(right.name));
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
                    formError.value = error.response?.data?.message || 'Unable to save the training level. Please try again.';
                } finally {
                    saving.value = false;
                }
            };

            const confirmDelete = async (trainingLevel) => {
                const result = await Swal.fire({
                    title: 'Delete training level?',
                    text: `${trainingLevel.name} can only be deleted if no students are assigned to it.`,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#d33',
                    confirmButtonText: 'Delete'
                });
                if (!result.isConfirmed) return;

                pageError.value = '';
                try {
                    const response = await axios.delete(
                        @json(url('/training-levels')) + '/' + encodeURIComponent(trainingLevel.id)
                    );
                    trainingLevels.value = trainingLevels.value.filter(item => item.id !== trainingLevel.id);
                    Swal.fire({
                        icon: 'success',
                        title: response.data.message,
                        toast: true,
                        timer: 2500,
                        position: 'top-end',
                        showConfirmButton: false
                    });
                } catch (error) {
                    pageError.value = error.response?.data?.message || 'Unable to delete the training level. Please try again.';
                }
            };

            onMounted(() => {
                axios.defaults.headers.common['X-CSRF-TOKEN'] = document
                    .querySelector('meta[name="csrf-token"]')
                    .getAttribute('content');
            });

            return { trainingLevels, form, formErrors, formError, pageError, saving, openAdd, openEdit, save, confirmDelete };
        }
    }).mount('#training-levels');
</script>
@endsection
