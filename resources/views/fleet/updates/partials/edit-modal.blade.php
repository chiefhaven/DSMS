@php
    $modalId = 'edit-vehicle-modal-'.$fleet->getKey();
    $promptModalId = 'vehicle-update-prompt-'.$fleet->getKey();
    $errorStep = $errors->has('odometer_km') || $errors->has('odometer_reading_date')
        || $errors->has('odometer_picture') ? 0
        : ($errors->has('service_date') || $errors->has('service_date_picture') ? 1
        : ($errors->has('roadworthiness_expiry') || $errors->has('roadworthiness_picture') ? 2
        : ($errors->has('insurance_expiry') || $errors->has('insurance_picture') ? 3 : 0)));
    $openFormOnLoad = ($errors->any() && (string) old('fleet_id') === (string) $fleet->getKey())
        || (string) request('edit_vehicle') === (string) $fleet->getKey();
    $openPromptOnLoad = $autoOpenVehicleModal ?? false;
@endphp

<div data-vue-fleet-update-controller>
@if ($openPromptOnLoad)
    <div class="modal fade"
         id="{{ $promptModalId }}"
         tabindex="-1"
         aria-labelledby="{{ $promptModalId }}-title"
         aria-hidden="true"
         data-vehicle-update-prompt
         data-form-modal-id="{{ $modalId }}"
         data-open-on-load="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header bg-primary">
                    <h2 class="modal-title fs-5 text-white" id="{{ $promptModalId }}-title">Vehicle details need updating</h2>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-0">
                        Please update your vehicle's odometer, service date, COF and insurance details.
                        Photos are required, and updates are sent for approval.
                    </p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-alt-secondary" data-bs-dismiss="modal">Later</button>
                    <button type="button" class="btn btn-primary" data-open-vehicle-update-form @click="openFormFromPrompt">Update</button>
                </div>
            </div>
        </div>
    </div>
@endif

<div class="modal fade"
     id="{{ $modalId }}"
     tabindex="-1"
     aria-labelledby="{{ $modalId }}-title"
     aria-hidden="true"
     data-fleet-update-modal
     data-open-on-load="{{ $openFormOnLoad ? 'true' : 'false' }}"
     data-error-step="{{ $errorStep }}">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content border-0 shadow-lg block block-rounded block-themed mb-0"
              method="POST" action="{{ route('my-vehicle.store', $fleet) }}" enctype="multipart/form-data" @submit="validateSteps">
            <div class="block-header bg-primary">
                <h3 class="block-title text-white" id="{{ $modalId }}-title">Edit vehicle details</h3>
                <div class="block-options">
                    <button type="button" class="btn-block-option text-white" data-bs-dismiss="modal" aria-label="Close">
                        <i class="fa fa-times" aria-hidden="true"></i>
                    </button>
                </div>
            </div>

            @csrf
            <input type="hidden" name="fleet_id" value="{{ $fleet->getKey() }}">
            <div class="modal-body block-content py-3 px-4">
                <div class="fs-sm text-muted mb-3">{{ $fleet->car_brand_model }} · {{ $fleet->car_registration_number }}</div>
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="fw-semibold" data-fleet-step-title>Step @{{ currentStep + 1 }} of 4</span>
                    <span class="text-muted fs-sm">Supporting photos are required</span>
                </div>
                <div class="progress mb-4" role="progressbar" aria-label="Vehicle update progress" aria-valuemin="1" aria-valuemax="4" :aria-valuenow="currentStep + 1" style="height: 5px;">
                    <div class="progress-bar" data-fleet-progress :style="{ width: ((currentStep + 1) / 4 * 100) + '%' }"></div>
                </div>

                @if ($errors->has('fleet'))
                    <div class="alert alert-danger" role="alert">{{ $errors->first('fleet') }}</div>
                @endif

                <div data-fleet-step="0" v-show="currentStep === 0">
                    <h3 class="h5 mb-1">Current odometer</h3>
                    <p class="text-muted fs-sm mb-3">Enter the vehicle's current odometer reading.</p>
                    <label class="form-label" for="odometer-{{ $fleet->getKey() }}">Current odometer (km)</label>
                    <input class="form-control @error('odometer_km') is-invalid @enderror"
                           id="odometer-{{ $fleet->getKey() }}" name="odometer_km" type="number" min="0" step="1"
                           value="{{ old('odometer_km', $currentOdometerKm ?? $fleet->odometer_km) }}" data-step-required :required="currentStep === 0">
                    @error('odometer_km')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                    <div class="mt-3">
                        <label class="form-label" for="odometer-reading-date-{{ $fleet->getKey() }}">Odometer reading date</label>
                        <input class="form-control js-datepicker @error('odometer_reading_date') is-invalid @enderror"
                               id="odometer-reading-date-{{ $fleet->getKey() }}" name="odometer_reading_date" type="text"
                               placeholder="YYYY-MM-DD" autocomplete="off" pattern="[0-9]{4}-[0-9]{2}-[0-9]{2}"
                               value="{{ old('odometer_reading_date', now()->format('Y-m-d')) }}" data-step-required :required="currentStep === 0">
                        <div class="form-text">The date this odometer reading was recorded.</div>
                        @error('odometer_reading_date')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="mt-3">
                        <label class="form-label" for="odometer-picture-{{ $fleet->getKey() }}">Odometer photo</label>
                        <input class="form-control @error('odometer_picture') is-invalid @enderror"
                               id="odometer-picture-{{ $fleet->getKey() }}" name="odometer_picture" type="file"
                               accept=".jpg,.jpeg,.png,image/jpeg,image/png" data-step-required :required="currentStep === 0">
                        <div class="form-text">Required JPG or PNG, maximum 2 MB.</div>
                        @error('odometer_picture')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>
                <div data-fleet-step="1" v-show="currentStep === 1">
                            <h3 class="h5 mb-1">Last service date</h3>
                            <p class="text-muted fs-sm mb-3">Enter the date of the vehicle's most recent service.</p>
                            <label class="form-label" for="service-date-{{ $fleet->getKey() }}">Last service date</label>
                            <input class="form-control js-datepicker @error('service_date') is-invalid @enderror"
                                   id="service-date-{{ $fleet->getKey() }}" name="service_date" type="text"
                                   placeholder="YYYY-MM-DD" autocomplete="off" pattern="[0-9]{4}-[0-9]{2}-[0-9]{2}"
                                   value="{{ old('service_date', $fleet->service_date?->format('Y-m-d')) }}" data-step-required :required="currentStep === 1">
                            @error('service_date')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                            <div class="mt-3">
                                <label class="form-label" for="service-date-picture-{{ $fleet->getKey() }}">Service record photo</label>
                                <input class="form-control @error('service_date_picture') is-invalid @enderror"
                                       id="service-date-picture-{{ $fleet->getKey() }}" name="service_date_picture" type="file"
                                       accept=".jpg,.jpeg,.png,image/jpeg,image/png" data-step-required :required="currentStep === 1">
                                <div class="form-text">Required JPG or PNG, maximum 2 MB.</div>
                                @error('service_date_picture')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <div data-fleet-step="2" v-show="currentStep === 2">
                            <h3 class="h5 mb-1">Certificate of Fitness (COF)</h3>
                            <p class="text-muted fs-sm mb-3">Enter the expiry date shown on the vehicle's COF.</p>
                            <label class="form-label" for="cof-due-{{ $fleet->getKey() }}">COF due date</label>
                            <input class="form-control js-datepicker @error('roadworthiness_expiry') is-invalid @enderror"
                                   id="cof-due-{{ $fleet->getKey() }}" name="roadworthiness_expiry" type="text"
                                   placeholder="YYYY-MM-DD" autocomplete="off" pattern="[0-9]{4}-[0-9]{2}-[0-9]{2}"
                                   value="{{ old('roadworthiness_expiry', $fleet->roadworthiness_expiry?->format('Y-m-d')) }}" data-step-required :required="currentStep === 2">
                            @error('roadworthiness_expiry')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                            <div class="mt-3">
                                <label class="form-label" for="cof-picture-{{ $fleet->getKey() }}">COF photo</label>
                                <input class="form-control @error('roadworthiness_picture') is-invalid @enderror"
                                       id="cof-picture-{{ $fleet->getKey() }}" name="roadworthiness_picture" type="file"
                                       accept=".jpg,.jpeg,.png,image/jpeg,image/png" data-step-required :required="currentStep === 2">
                                <div class="form-text">Required JPG or PNG, maximum 2 MB.</div>
                                @error('roadworthiness_picture')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <div data-fleet-step="3" v-show="currentStep === 3">
                            <h3 class="h5 mb-1">Insurance</h3>
                            <p class="text-muted fs-sm mb-3">Enter the expiry date shown on the vehicle's insurance documents.</p>
                            <label class="form-label" for="insurance-due-{{ $fleet->getKey() }}">Insurance due date</label>
                            <input class="form-control js-datepicker @error('insurance_expiry') is-invalid @enderror"
                                   id="insurance-due-{{ $fleet->getKey() }}" name="insurance_expiry" type="text"
                                   placeholder="YYYY-MM-DD" autocomplete="off" pattern="[0-9]{4}-[0-9]{2}-[0-9]{2}"
                                   value="{{ old('insurance_expiry', $fleet->insurance_expiry?->format('Y-m-d')) }}" data-step-required :required="currentStep === 3">
                            @error('insurance_expiry')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                            <div class="mt-3">
                                <label class="form-label" for="insurance-picture-{{ $fleet->getKey() }}">Insurance document photo</label>
                                <input class="form-control @error('insurance_picture') is-invalid @enderror"
                                       id="insurance-picture-{{ $fleet->getKey() }}" name="insurance_picture" type="file"
                                       accept=".jpg,.jpeg,.png,image/jpeg,image/png" data-step-required :required="currentStep === 3">
                                <div class="form-text">Required JPG or PNG, maximum 2 MB.</div>
                                @error('insurance_picture')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
            </div>

            <div class="modal-footer block-content block-content-full bg-body-light d-flex justify-content-between align-items-center">
                        <button class="btn btn-alt-secondary" type="button" data-fleet-step-back :disabled="currentStep === 0" @click="showStep(currentStep - 1)">
                            <i class="fa fa-arrow-left me-1" aria-hidden="true"></i>Back
                        </button>
                        <div class="d-flex gap-2">
                            <button class="btn btn-alt-secondary rounded-pill px-4" type="button" data-bs-dismiss="modal">Cancel</button>
                            <button class="btn btn-primary rounded-pill px-4" type="button" data-fleet-step-next v-show="currentStep < 3" @click="nextStep">
                                Continue<i class="fa fa-arrow-right ms-1" aria-hidden="true"></i>
                            </button>
                            <button class="btn btn-primary rounded-pill px-4" type="submit" data-fleet-step-submit v-show="currentStep === 3">
                                Submit
                            </button>
                        </div>
            </div>
        </form>
    </div>
</div>
</div>

@push('scripts')
    <script>
        document.querySelectorAll('[data-vue-fleet-update-controller]').forEach((root) => {
            Vue.createApp({
                setup() {
                    const currentStep = Vue.ref(0);
                    let formModal;
                    let steps = [];

                    const showStep = (index) => {
                        currentStep.value = Math.max(0, Math.min(index, steps.length - 1));
                    };

                    const nextStep = () => {
                        const requiredFields = Array.from(
                            steps[currentStep.value].querySelectorAll('[data-step-required]')
                        );
                        for (const requiredField of requiredFields) {
                            if (!requiredField.checkValidity()) {
                                requiredField.reportValidity();
                                return;
                            }
                        }
                        showStep(currentStep.value + 1);
                    };

                    const validateSteps = (event) => {
                        for (let stepIndex = 0; stepIndex < steps.length; stepIndex += 1) {
                            const requiredFields = Array.from(
                                steps[stepIndex].querySelectorAll('[data-step-required]')
                            );
                            for (const requiredField of requiredFields) {
                                requiredField.required = true;
                                if (!requiredField.checkValidity()) {
                                    event.preventDefault();
                                    showStep(stepIndex);
                                    Vue.nextTick(() => requiredField.reportValidity());
                                    return;
                                }
                            }
                        }
                    };

                    const openFormFromPrompt = () => {
                        const prompt = root.querySelector('[data-vehicle-update-prompt]');
                        prompt.addEventListener('hidden.bs.modal', () => {
                            const instance = bootstrap.Modal.getInstance(formModal)
                                || new bootstrap.Modal(formModal);
                            instance.show();
                        }, { once: true });

                        const instance = bootstrap.Modal.getInstance(prompt)
                            || new bootstrap.Modal(prompt);
                        instance.hide();
                    };

                    Vue.onMounted(() => {
                        formModal = root.querySelector('[data-fleet-update-modal]');
                        if (!formModal) {
                            throw new Error('Fleet update form modal was not found.');
                        }
                        steps = Array.from(formModal.querySelectorAll('[data-fleet-step]'));

                        if (typeof $ !== 'undefined' && $.fn.datepicker) {
                            $(formModal).find('.js-datepicker').datepicker({
                                format: 'yyyy-mm-dd',
                                autoclose: true,
                                todayHighlight: true,
                            });
                            $(formModal).find('[name="odometer_reading_date"]').datepicker('setEndDate', new Date());
                        }

                        formModal.addEventListener('hidden.bs.modal', () => showStep(0));

                        if (formModal.dataset.openOnLoad === 'true') {
                            const errorStep = Number.parseInt(formModal.dataset.errorStep, 10);
                            showStep(Number.isNaN(errorStep) ? 0 : errorStep);
                            const trigger = document.querySelector(`[data-bs-target="#${formModal.id}"]`);
                            if (trigger) {
                                trigger.click();
                            }
                        }

                        const prompt = root.querySelector('[data-vehicle-update-prompt]');
                        if (prompt && prompt.dataset.openOnLoad === 'true') {
                            const instance = bootstrap.Modal.getInstance(prompt)
                                || new bootstrap.Modal(prompt);
                            instance.show();
                        }
                    });

                    return { currentStep, nextStep, openFormFromPrompt, showStep, validateSteps };
                },
            }).mount(root);
        });
    </script>
@endpush
