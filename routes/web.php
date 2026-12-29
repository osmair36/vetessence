<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/', [\App\Http\Controllers\Public\PublicSiteController::class, 'home'])->name('home');
Route::get('/servicos', [\App\Http\Controllers\Public\PublicSiteController::class, 'services'])->name('public.services');
Route::get('/a-clinica', [\App\Http\Controllers\Public\PublicSiteController::class, 'clinic'])->name('public.clinic');
Route::get('/contato', [\App\Http\Controllers\Public\PublicSiteController::class, 'contact'])->name('public.contact');
Route::get('/offline', [\App\Http\Controllers\Public\PwaController::class, 'offline'])
    ->withoutMiddleware([
        \App\Http\Middleware\EncryptCookies::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        \App\Http\Middleware\VerifyCsrfToken::class,
    ])
    ->name('pwa.offline');
Route::get('/instalar-app', [\App\Http\Controllers\Public\PwaController::class, 'install'])->name('pwa.install');
Route::get('/pwa/health', [\App\Http\Controllers\Public\PwaController::class, 'health'])->name('pwa.health');

Route::middleware('guest')->group(function () {
    Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('login', [AuthenticatedSessionController::class, 'store']);
    
    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])->name('password.email');
    
    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('reset-password', [NewPasswordController::class, 'store'])->name('password.update');
});

// Public prescription verification (QR code scan) — no auth required, rate-limited
Route::get('r/{hash}', 'App\Http\Controllers\PublicPrescriptionController@verify')
    ->name('prescriptions.verify')
    ->middleware('throttle:10,1');

Route::middleware('auth')->group(function () {
    Route::get('verify-email', [EmailVerificationPromptController::class, '__invoke'])->name('verification.notice');
    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])->name('password.confirm');
    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store']);
    
    Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->name('verification.send');
    
    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    Route::post('session/tab-logout', [AuthenticatedSessionController::class, 'tabLogout'])->name('session.tab-logout');
});

// Documentation diagrams (BPMN SVGs) — slug sem extensão para nginx não interceptar
Route::get('docs/imagem/{slug}', function (string $slug) {
    $slug = basename($slug);
    $path = storage_path("docs/diagrams/{$slug}.svg");
    if (!file_exists($path)) {
        abort(404);
    }
    return response()->file($path, ['Content-Type' => 'image/svg+xml']);
})->name('docs.diagrams');

Route::middleware(['auth'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/quick-search', [DashboardController::class, 'quickSearch'])->name('dashboard.quick-search');
    Route::get('/notificacoes/banho-tosa', [\App\Http\Controllers\GroomingNotificationController::class, 'index'])->name('notifications.grooming.index');
    Route::post('/notificacoes/banho-tosa/marcar-lido', [\App\Http\Controllers\GroomingNotificationController::class, 'markAsRead'])->name('notifications.grooming.read');
    Route::get('/whatsapp/status-global', [\App\Http\Controllers\MyZapController::class, 'globalStatus'])->name('myzap.global-status');

    // Tutores
    Route::resource('tutors', 'App\Http\Controllers\TutorController')->names([
        'index' => 'tutors.index',
        'create' => 'tutors.create',
        'store' => 'tutors.store',
        'show' => 'tutors.show',
        'edit' => 'tutors.edit',
        'update' => 'tutors.update',
        'destroy' => 'tutors.destroy',
    ]);
    Route::get('tutors/{tutor}/print', 'App\Http\Controllers\TutorController@print')->name('tutors.print');
    Route::get('tutors/{tutor}/pdf', 'App\Http\Controllers\TutorController@pdf')->name('tutors.pdf');

    // CRM & Conta-Corrente do Tutor (Etapa 2)
    Route::get('crm', [\App\Http\Controllers\CrmController::class, 'index'])->name('crm.index');
    Route::post('crm/segmentos', [\App\Http\Controllers\CrmController::class, 'storeSegment'])->name('crm.segments.store');
    Route::delete('crm/segmentos/{segment}', [\App\Http\Controllers\CrmController::class, 'destroySegment'])->name('crm.segments.destroy');

    Route::get('tutors/{tutor}/extrato', [\App\Http\Controllers\TutorAccountController::class, 'statement'])->name('tutors.statement');
    Route::post('tutors/{tutor}/conta-corrente/credito', [\App\Http\Controllers\TutorAccountController::class, 'depositCredit'])->name('tutors.account.credit');
    Route::post('tutors/{tutor}/conta-corrente/debito', [\App\Http\Controllers\TutorAccountController::class, 'authorizeDebit'])->name('tutors.account.debit');
    Route::post('tutors/{tutor}/conta-corrente/quitar', [\App\Http\Controllers\TutorAccountController::class, 'settleDebit'])->name('tutors.account.settle');
    Route::post('tutors/{tutor}/conta-corrente/ajuste', [\App\Http\Controllers\TutorAccountController::class, 'recordAdjustment'])->name('tutors.account.adjust');
    Route::post('tutors/{tutor}/contatos', [\App\Http\Controllers\TutorAccountController::class, 'storeContact'])->name('tutors.contacts.store');

    // Políticas Comerciais e Gestão Avançada de Preços (Etapa 3)
    Route::get('precos', [\App\Http\Controllers\PricingController::class, 'index'])->name('pricing.index');
    Route::post('precos/tabelas', [\App\Http\Controllers\PricingController::class, 'storeTable'])->name('pricing.tables.store');
    Route::delete('precos/tabelas/{priceTable}', [\App\Http\Controllers\PricingController::class, 'destroyTable'])->name('pricing.tables.destroy');
    Route::post('precos/tabelas/{priceTable}/itens', [\App\Http\Controllers\PricingController::class, 'storeTableItem'])->name('pricing.tables.items.store');
    Route::delete('precos/tabelas/itens/{item}', [\App\Http\Controllers\PricingController::class, 'destroyTableItem'])->name('pricing.tables.items.destroy');
    Route::post('precos/promocoes', [\App\Http\Controllers\PricingController::class, 'storePromotion'])->name('pricing.promotions.store');
    Route::patch('precos/promocoes/{promotion}/toggle', [\App\Http\Controllers\PricingController::class, 'togglePromotion'])->name('pricing.promotions.toggle');
    Route::delete('precos/promocoes/{promotion}', [\App\Http\Controllers\PricingController::class, 'destroyPromotion'])->name('pricing.promotions.destroy');
    Route::post('precos/grupos', [\App\Http\Controllers\PricingController::class, 'storeGroup'])->name('pricing.groups.store');
    Route::post('precos/grupos/{group}/tutores', [\App\Http\Controllers\PricingController::class, 'attachTutorToGroup'])->name('pricing.groups.tutors.attach');
    Route::delete('precos/grupos/{group}/tutores/{tutor}', [\App\Http\Controllers\PricingController::class, 'detachTutorFromGroup'])->name('pricing.groups.tutors.detach');
    Route::delete('precos/grupos/{group}', [\App\Http\Controllers\PricingController::class, 'destroyGroup'])->name('pricing.groups.destroy');
    Route::post('precos/reajuste/simular', [\App\Http\Controllers\PricingController::class, 'simulateBulk'])->name('pricing.bulk.simulate');
    Route::post('precos/reajuste/aplicar', [\App\Http\Controllers\PricingController::class, 'applyBulk'])->name('pricing.bulk.apply');
    Route::post('precos/simular-item', [\App\Http\Controllers\PricingController::class, 'simulateItem'])->name('pricing.simulate-item');

    // Pets
    Route::resource('pets', 'App\Http\Controllers\PetController')->names([
        'index' => 'pets.index',
        'create' => 'pets.create',
        'store' => 'pets.store',
        'show' => 'pets.show',
        'edit' => 'pets.edit',
        'update' => 'pets.update',
        'destroy' => 'pets.destroy',
    ]);
    Route::get('pets/{pet}/timeline', 'App\Http\Controllers\PatientTimelineController@index')->name('pets.timeline');
    Route::get('pets/{pet}/print', 'App\Http\Controllers\PetController@print')->name('pets.print');
    Route::get('pets/{pet}/pdf', 'App\Http\Controllers\PetController@pdf')->name('pets.pdf');
    Route::get('pets/{pet}/photo', 'App\Http\Controllers\PetController@photo')->name('pets.photo');
    Route::post('pets/{pet}/approve-portal', 'App\Http\Controllers\PetController@approvePortal')->name('pets.approve-portal');
    Route::post('pets/{pet}/deactivate', 'App\Http\Controllers\PetController@deactivate')->name('pets.deactivate');
    Route::post('pets/{pet}/reactivate', 'App\Http\Controllers\PetController@reactivate')->name('pets.reactivate');
    Route::post('pets/{pet}/toggle-notifications', 'App\Http\Controllers\PetController@toggleNotifications')->name('pets.toggle-notifications');

    // Exames e Resultados em PDF na ficha do Pet (armazenamento privado, rotas autenticadas e autorizadas)
    Route::post('pets/{pet}/exam-results', [\App\Http\Controllers\PetExamResultController::class, 'store'])
        ->name('pets.exam-results.store');
    Route::put('pets/{pet}/exam-results/{examResult}', [\App\Http\Controllers\PetExamResultController::class, 'update'])
        ->name('pets.exam-results.update');
    Route::post('pets/{pet}/exam-results/{examResult}/attachments', [\App\Http\Controllers\PetExamResultController::class, 'attachMore'])
        ->name('pets.exam-results.attach-more');
    Route::delete('pets/{pet}/exam-results/{examResult}', [\App\Http\Controllers\PetExamResultController::class, 'destroyResult'])
        ->name('pets.exam-results.destroy');
    Route::get('pets/{pet}/exam-results/{examResult}/history', [\App\Http\Controllers\PetExamResultController::class, 'history'])
        ->name('pets.exam-results.history');
    Route::get('pets/{pet}/exam-results/attachments/{attachment}/viewer', [\App\Http\Controllers\PetExamResultController::class, 'viewer'])
        ->name('pets.exam-results.attachments.viewer');
    Route::get('pets/{pet}/exam-results/attachments/{attachment}/stream', [\App\Http\Controllers\PetExamResultController::class, 'stream'])
        ->name('pets.exam-results.attachments.stream');
    Route::get('pets/{pet}/exam-results/attachments/{attachment}/download', [\App\Http\Controllers\PetExamResultController::class, 'download'])
        ->name('pets.exam-results.attachments.download');
    Route::post('pets/{pet}/exam-results/attachments/{attachment}/replace', [\App\Http\Controllers\PetExamResultController::class, 'replaceAttachment'])
        ->name('pets.exam-results.attachments.replace');
    Route::delete('pets/{pet}/exam-results/attachments/{attachment}', [\App\Http\Controllers\PetExamResultController::class, 'archiveAttachment'])
        ->name('pets.exam-results.attachments.archive');
    Route::post('pets/{pet}/exam-results/{examResult}/toggle-portal-share', [\App\Http\Controllers\PetExamResultController::class, 'togglePortalShare'])
        ->name('pets.exam-results.toggle-portal-share');
    Route::post('portal-publication/{type}/{id}/toggle', [\App\Http\Controllers\PortalPublicationController::class, 'toggle'])
        ->name('portal-publication.toggle');

    // Patient Flow Board (must be before appointments resource)
    Route::get('appointments/flow-data', 'App\Http\Controllers\AppointmentController@flowData')->name('appointments.flow-data');
    Route::get('appointments/flow-board', 'App\Http\Controllers\AppointmentController@flowBoard')->name('appointments.flow-board');
    Route::patch('appointments/{appointment}/status', 'App\Http\Controllers\AppointmentController@updateStatus')->name('appointments.update-status');

    // Appointments
    Route::get('appointments/calendar-json', 'App\Http\Controllers\Api\AppointmentController@calendar')->name('appointments.calendar-json');
    Route::resource('appointments', 'App\Http\Controllers\AppointmentController')->names([
        'index' => 'appointments.index',
        'create' => 'appointments.create',
        'store' => 'appointments.store',
        'show' => 'appointments.show',
        'edit' => 'appointments.edit',
        'update' => 'appointments.update',
        'destroy' => 'appointments.destroy',
    ]);
    Route::put('appointments/{appointment}/reschedule', 'App\Http\Controllers\AppointmentController@reschedule')->name('appointments.reschedule');

    // Agenda Consolidada, Recursos Compartilhados e Lista de Espera (Etapa 5)
    Route::get('agenda-consolidada', [\App\Http\Controllers\ConsolidatedScheduleController::class, 'index'])->name('schedule.consolidated');
    Route::get('recursos', [\App\Http\Controllers\ClinicResourceController::class, 'index'])->name('clinic-resources.index');
    Route::post('recursos', [\App\Http\Controllers\ClinicResourceController::class, 'store'])->name('clinic-resources.store');
    Route::patch('recursos/{clinicResource}/toggle', [\App\Http\Controllers\ClinicResourceController::class, 'toggle'])->name('clinic-resources.toggle');
    Route::post('recursos/{clinicResource}/bloqueios', [\App\Http\Controllers\ClinicResourceController::class, 'storeBlock'])->name('clinic-resources.blocks.store');
    Route::delete('recursos/bloqueios/{resourceBlock}', [\App\Http\Controllers\ClinicResourceController::class, 'destroyBlock'])->name('clinic-resources.blocks.destroy');
    Route::get('lista-espera', [\App\Http\Controllers\WaitlistController::class, 'index'])->name('waitlist.index');
    Route::post('lista-espera', [\App\Http\Controllers\WaitlistController::class, 'store'])->name('waitlist.store');
    Route::post('lista-espera/{waitlist}/notificar', [\App\Http\Controllers\WaitlistController::class, 'notify'])->name('waitlist.notify');
    Route::post('lista-espera/{waitlist}/converter', [\App\Http\Controllers\WaitlistController::class, 'convert'])->name('waitlist.convert');
    Route::post('lista-espera/{waitlist}/cancelar', [\App\Http\Controllers\WaitlistController::class, 'cancel'])->name('waitlist.cancel');

    // Biblioteca Clínica, Modelos SOAP, Farmacologia Integrada e Governança (Etapa 6)
    Route::get('biblioteca-clinica', [\App\Http\Controllers\ClinicalLibraryController::class, 'index'])->name('clinical-library.index');
    Route::get('biblioteca-clinica/pesquisa', [\App\Http\Controllers\ClinicalLibraryController::class, 'search'])->name('clinical-library.search');
    Route::post('biblioteca-clinica/entradas', [\App\Http\Controllers\ClinicalLibraryController::class, 'storeEntry'])->name('clinical-library.entries.store');
    Route::put('biblioteca-clinica/entradas/{entry}', [\App\Http\Controllers\ClinicalLibraryController::class, 'updateEntry'])->name('clinical-library.entries.update');
    Route::post('biblioteca-clinica/modelos-soap', [\App\Http\Controllers\ClinicalLibraryController::class, 'storeTemplate'])->name('clinical-library.templates.store');
    Route::post('biblioteca-clinica/bulario', [\App\Http\Controllers\ClinicalLibraryController::class, 'storeDrug'])->name('clinical-library.drugs.store');
    Route::post('biblioteca-clinica/governanca/{type}/{id}/revisar', [\App\Http\Controllers\ClinicalLibraryController::class, 'submitReview'])->name('clinical-library.governance.review');
    Route::post('biblioteca-clinica/governanca/{type}/{id}/aprovar', [\App\Http\Controllers\ClinicalLibraryController::class, 'approve'])->name('clinical-library.governance.approve');
    Route::post('biblioteca-clinica/governanca/{type}/{id}/status', [\App\Http\Controllers\ClinicalLibraryController::class, 'transitionStatus'])->name('clinical-library.governance.status');
    Route::post('farmacologia/verificar-prescricao', [\App\Http\Controllers\ClinicalLibraryController::class, 'evaluatePrescription'])->name('pharmacology.evaluate');

    // Medical Records
    Route::get('medical-records/{medicalRecord}/print', 'App\Http\Controllers\MedicalRecordController@print')->name('medical-records.print');
    Route::get('medical-records/{medicalRecord}/pdf', 'App\Http\Controllers\MedicalRecordController@pdf')->name('medical-records.pdf');
    Route::get('pets/{pet}/medical-records/print', 'App\Http\Controllers\MedicalRecordController@petHistoryPrint')->name('pets.medical-records.print');
    Route::get('pets/{pet}/medical-records/pdf', 'App\Http\Controllers\MedicalRecordController@petHistoryPdf')->name('pets.medical-records.pdf');
    Route::resource('medical-records', 'App\Http\Controllers\MedicalRecordController')->names([
        'index' => 'medical-records.index',
        'create' => 'medical-records.create',
        'store' => 'medical-records.store',
        'show' => 'medical-records.show',
        'edit' => 'medical-records.edit',
        'update' => 'medical-records.update',
        'destroy' => 'medical-records.destroy',
    ]);
    Route::post('medical-records/{medicalRecord}/generate-invoice', 'App\Http\Controllers\MedicalRecordController@generateInvoice')
        ->name('medical-records.generate-invoice');

    // Application Schedule (cálculo automático de próxima aplicação de produtos veterinários)
    Route::post('application-schedule/calculate', [\App\Http\Controllers\ApplicationScheduleController::class, 'calculate'])
        ->name('application-schedule.calculate');

    // Vaccinations (Unificado: Vacinas, Vermífugos e Antiparasitários)
    Route::get('vaccinations/report/print', 'App\Http\Controllers\VaccinationController@reportPrint')->name('vaccinations.report.print');
    Route::get('vaccinations/report/pdf', 'App\Http\Controllers\VaccinationController@reportPdf')->name('vaccinations.report.pdf');
    Route::get('pets/{pet}/vaccination-card/print', 'App\Http\Controllers\VaccinationController@cardPrint')->name('pets.vaccinations.card.print');
    Route::get('pets/{pet}/vaccination-card/pdf', 'App\Http\Controllers\VaccinationController@cardPdf')->name('pets.vaccinations.card.pdf');
    Route::get('pets/{pet}/preventive-history/print', 'App\Http\Controllers\VaccinationController@petHistoryPrint')->name('pets.preventive.print');
    Route::get('pets/{pet}/preventive-history/pdf', 'App\Http\Controllers\VaccinationController@petHistoryPdf')->name('pets.preventive.pdf');
    Route::get('vaccinations/forecast', 'App\Http\Controllers\VaccinationController@forecast')->name('vaccinations.forecast');
    Route::post('vaccinations/{vaccination}/confirm', 'App\Http\Controllers\VaccinationController@confirmApplication')->name('vaccinations.confirm');
    Route::post('vaccinations/{vaccination}/reschedule', 'App\Http\Controllers\VaccinationController@reschedule')->name('vaccinations.reschedule');
    Route::post('vaccinations/{vaccination}/cancel', 'App\Http\Controllers\VaccinationController@cancelScheduled')->name('vaccinations.cancel');
    Route::patch('vaccinations/{vaccination}/status', 'App\Http\Controllers\VaccinationController@updateStatus')->name('vaccinations.update-status');
    Route::resource('vaccinations', 'App\Http\Controllers\VaccinationController')->names([
        'index' => 'vaccinations.index',
        'create' => 'vaccinations.create',
        'store' => 'vaccinations.store',
        'show' => 'vaccinations.show',
        'edit' => 'vaccinations.edit',
        'update' => 'vaccinations.update',
        'destroy' => 'vaccinations.destroy',
    ]);

    // Exams
    Route::get('exams/{exam}/print', 'App\Http\Controllers\ExamController@print')->name('exams.print');
    Route::get('exams/{exam}/pdf', 'App\Http\Controllers\ExamController@pdf')->name('exams.pdf');
    Route::resource('exams', 'App\Http\Controllers\ExamController')->names([
        'index' => 'exams.index',
        'create' => 'exams.create',
        'store' => 'exams.store',
        'show' => 'exams.show',
        'edit' => 'exams.edit',
        'update' => 'exams.update',
        'destroy' => 'exams.destroy',
    ]);

    // Surgeries
    Route::get('surgeries/{surgery}/print', 'App\Http\Controllers\SurgeryController@print')->name('surgeries.print');
    Route::get('surgeries/{surgery}/pdf', 'App\Http\Controllers\SurgeryController@pdf')->name('surgeries.pdf');
    Route::resource('surgeries', 'App\Http\Controllers\SurgeryController')->names([
        'index' => 'surgeries.index',
        'create' => 'surgeries.create',
        'store' => 'surgeries.store',
        'show' => 'surgeries.show',
        'edit' => 'surgeries.edit',
        'update' => 'surgeries.update',
        'destroy' => 'surgeries.destroy',
    ]);

    // Prescriptions
    Route::resource('prescriptions', 'App\Http\Controllers\PrescriptionController')->names([
        'index' => 'prescriptions.index',
        'create' => 'prescriptions.create',
        'store' => 'prescriptions.store',
        'show' => 'prescriptions.show',
        'edit' => 'prescriptions.edit',
        'update' => 'prescriptions.update',
        'destroy' => 'prescriptions.destroy',
    ]);

    // Convênios
    Route::resource('convenios', 'App\Http\Controllers\ConvenioController')->names([
        'index' => 'convenios.index',
        'create' => 'convenios.create',
        'store' => 'convenios.store',
        'show' => 'convenios.show',
        'edit' => 'convenios.edit',
        'update' => 'convenios.update',
        'destroy' => 'convenios.destroy',
    ]);

    // Invoices
    Route::resource('invoices', 'App\Http\Controllers\InvoiceController')->names([
        'index' => 'invoices.index',
        'create' => 'invoices.create',
        'store' => 'invoices.store',
        'show' => 'invoices.show',
        'edit' => 'invoices.edit',
        'update' => 'invoices.update',
        'destroy' => 'invoices.destroy',
    ]);
    
    Route::get('invoices/{invoice}/print', 'App\Http\Controllers\InvoiceController@print')->name('invoices.print');
    Route::get('invoices/{invoice}/pdf', 'App\Http\Controllers\InvoiceController@pdf')->name('invoices.pdf');
    Route::get('invoices/{invoice}/pix', 'App\Http\Controllers\InvoiceController@generatePix')->name('invoices.pix');
    Route::post('invoices/{invoice}/pay', 'App\Http\Controllers\InvoiceController@pay')->name('invoices.pay');
    Route::post('invoices/{invoice}/charge', 'App\Http\Controllers\InvoiceController@charge')->name('invoices.charge');
    Route::delete('invoices/{invoice}/cancel-pdv', 'App\Http\Controllers\InvoiceController@cancelPdvCharge')->name('invoices.cancel-pdv');
    Route::post('invoices/{invoice}/pay-with-gateway', 'App\Http\Controllers\InvoiceController@payWithGateway')->name('invoices.pay-with-gateway');
    Route::get('pinpdv/pre-venda/{identifier}', [\App\Http\Controllers\Api\PinPdvPollController::class, 'query'])->name('pinpdv.query');
    Route::post('invoices/{invoice}/cancel', 'App\Http\Controllers\InvoiceController@cancel')->name('invoices.cancel');
    Route::post('invoices/{invoice}/refund', 'App\Http\Controllers\InvoiceController@refund')->name('invoices.refund');
    Route::post('invoices/{invoice}/emitir-nota-fiscal', 'App\Http\Controllers\InvoiceController@emitirNotaFiscal')->name('invoices.emitir-nota-fiscal');

    // NFSe
    Route::get('nfse', 'App\Http\Controllers\NfseController@index')->name('nfse.index')->middleware('can:nfse.view');
    Route::get('nfse/config', 'App\Http\Controllers\NfseConfigController@edit')->name('nfse.config')->middleware('can:nfse-config.edit');
    Route::put('nfse/config', 'App\Http\Controllers\NfseConfigController@update')->name('nfse.config.update')->middleware('can:nfse-config.edit');
    Route::get('nfse/export', 'App\Http\Controllers\NfseController@exportForm')->name('nfse.export-form')->middleware('can:nfse.view');
    Route::post('nfse/export', 'App\Http\Controllers\NfseController@export')->name('nfse.export')->middleware('can:nfse.view');
    Route::get('nfse/{nfseInvoice}', 'App\Http\Controllers\NfseController@show')->name('nfse.show')->middleware('can:nfse.view');
    Route::get('nfse/{nfseInvoice}/xml', 'App\Http\Controllers\NfseController@downloadXml')->name('nfse.download-xml')->middleware('can:nfse.view');
    Route::get('nfse/{nfseInvoice}/pdf', 'App\Http\Controllers\NfseController@downloadPdf')->name('nfse.download-pdf')->middleware('can:nfse.view');
    Route::post('invoices/{invoice}/nfse-emitir', 'App\Http\Controllers\NfseController@emitir')->name('nfse.emitir')->middleware('can:nfse.emit');
    Route::post('invoices/{invoice}/nfse-cancelar', 'App\Http\Controllers\NfseController@cancelar')->name('nfse.cancelar')->middleware('can:nfse.cancel');

    // NF-e
    Route::get('nfe', 'App\Http\Controllers\NfeController@index')->name('nfe.index')->middleware('can:nfe.view');
    Route::get('nfe/config', 'App\Http\Controllers\NfeConfigController@edit')->name('nfe.config')->middleware('can:nfe-config.edit');
    Route::put('nfe/config', 'App\Http\Controllers\NfeConfigController@update')->name('nfe.config.update')->middleware('can:nfe-config.edit');
    Route::get('nfe/export', 'App\Http\Controllers\NfeController@exportForm')->name('nfe.export-form')->middleware('can:nfe.view');
    Route::post('nfe/export', 'App\Http\Controllers\NfeController@export')->name('nfe.export')->middleware('can:nfe.view');
    Route::get('nfe/{nfeInvoice}', 'App\Http\Controllers\NfeController@show')->name('nfe.show')->middleware('can:nfe.view');
    Route::get('nfe/{nfeInvoice}/xml', 'App\Http\Controllers\NfeController@downloadXml')->name('nfe.download-xml')->middleware('can:nfe.view');
    Route::get('nfe/{nfeInvoice}/pdf', 'App\Http\Controllers\NfeController@downloadPdf')->name('nfe.download-pdf')->middleware('can:nfe.view');
    Route::get('nfe/{nfeInvoice}/danfe', 'App\Http\Controllers\NfeController@downloadDanfe')->name('nfe.download-danfe')->middleware('can:nfe.view');
    Route::post('invoices/{invoice}/nfe-emitir', 'App\Http\Controllers\NfeController@emitir')->name('nfe.emitir')->middleware('can:nfe.emit');
    Route::post('invoices/{invoice}/nfe-cancelar', 'App\Http\Controllers\NfeController@cancelar')->name('nfe.cancelar')->middleware('can:nfe.cancel');

    // NFC-e
    Route::get('invoices/{invoice}/nfce-status/{nfceInvoiceId?}', 'App\Http\Controllers\InvoiceController@consultarNfceStatus')->name('nfce.consultar-status')->middleware('can:nfe.view');
    Route::get('nfce', 'App\Http\Controllers\NfceController@index')->name('nfce.index')->middleware('can:nfe.view');
    Route::get('nfce/{nfceInvoice}', 'App\Http\Controllers\NfceController@show')->name('nfce.show')->middleware('can:nfe.view');
    Route::get('nfce/{nfceInvoice}/xml', 'App\Http\Controllers\NfeController@downloadXml')->name('nfce.download-xml')->middleware('can:nfe.view');
    Route::get('nfce/{nfceInvoice}/pdf', 'App\Http\Controllers\NfeController@downloadPdf')->name('nfce.download-pdf')->middleware('can:nfe.view');
    Route::get('nfce/{nfceInvoice}/danfe', 'App\Http\Controllers\NfeController@downloadDanfe')->name('nfce.download-danfe')->middleware('can:nfe.view');

    // Config NF (unificada)
    Route::get('nf/config', 'App\Http\Controllers\NfConfigController@edit')->name('nf.config')->middleware('can:nfe-config.edit');

    // Products
    Route::get('products/inventory/print', 'App\Http\Controllers\ProductController@inventoryPrint')->name('products.inventory.print');
    Route::get('products/inventory/pdf', 'App\Http\Controllers\ProductController@inventoryPdf')->name('products.inventory.pdf');
    Route::resource('products', 'App\Http\Controllers\ProductController')->names([
        'index' => 'products.index',
        'create' => 'products.create',
        'store' => 'products.store',
        'show' => 'products.show',
        'edit' => 'products.edit',
        'update' => 'products.update',
        'destroy' => 'products.destroy',
    ]);

    // Services
    Route::resource('services', 'App\Http\Controllers\ServiceController')->names([
        'index' => 'services.index',
        'create' => 'services.create',
        'store' => 'services.store',
        'show' => 'services.show',
        'edit' => 'services.edit',
        'update' => 'services.update',
        'destroy' => 'services.destroy',
    ]);
    Route::put('services/type-map/{type}', 'App\Http\Controllers\ServiceController@updateTypeMap')
        ->name('services.type-map.update');

    // Medication reservations and fractional administration
    Route::post('medication-reservations', 'App\Http\Controllers\MedicationReservationController@store')->name('medication-reservations.store');
    Route::post('medication-reservations/{medicationReservation}/fulfill', 'App\Http\Controllers\MedicationReservationController@fulfill')->name('medication-reservations.fulfill');
    Route::post('medication-reservations/{medicationReservation}/administer', 'App\Http\Controllers\MedicationReservationController@administer')->name('medication-reservations.administer');
    Route::post('medication-reservations/{medicationReservation}/cancel', 'App\Http\Controllers\MedicationReservationController@cancel')->name('medication-reservations.cancel');

    // Stock
    Route::get('stock', 'App\Http\Controllers\StockController@dashboard')->name('stock.index');
    Route::get('stock/movements/print', 'App\Http\Controllers\StockController@movementsPrint')->name('stock.movements.print');
    Route::get('stock/movements/pdf', 'App\Http\Controllers\StockController@movementsPdf')->name('stock.movements.pdf');
    Route::get('stock/movements', 'App\Http\Controllers\StockController@movements')->name('stock.movements');
    Route::get('stock/reorder-suggestions', 'App\Http\Controllers\StockController@reorderSuggestions')->name('stock.reorder-suggestions');
    Route::post('stock/reorder-suggestions/convert', 'App\Http\Controllers\StockController@convertReorderToPurchaseOrder')->name('stock.reorder.convert');

    // Inventário Físico e Etiquetas (Etapa 4)
    Route::get('inventario', [\App\Http\Controllers\InventoryCountController::class, 'index'])->name('inventory-counts.index');
    Route::post('inventario', [\App\Http\Controllers\InventoryCountController::class, 'store'])->name('inventory-counts.store');
    Route::get('inventario/{inventoryCount}', [\App\Http\Controllers\InventoryCountController::class, 'show'])->name('inventory-counts.show');
    Route::post('inventario/{inventoryCount}/contar', [\App\Http\Controllers\InventoryCountController::class, 'recordItem'])->name('inventory-counts.record');
    Route::post('inventario/{inventoryCount}/submeter', [\App\Http\Controllers\InventoryCountController::class, 'submit'])->name('inventory-counts.submit');
    Route::post('inventario/{inventoryCount}/aprovar', [\App\Http\Controllers\InventoryCountController::class, 'approve'])->name('inventory-counts.approve');

    Route::get('etiquetas', [\App\Http\Controllers\LabelController::class, 'index'])->name('labels.index');
    Route::post('etiquetas/imprimir', [\App\Http\Controllers\LabelController::class, 'print'])->name('labels.print');
    Route::get('stock/expiring/print', 'App\Http\Controllers\StockController@expiringPrint')->name('stock.expiring.print');
    Route::get('stock/expiring/pdf', 'App\Http\Controllers\StockController@expiringPdf')->name('stock.expiring.pdf');
    Route::post('stock/expiring/settings', 'App\Http\Controllers\StockController@updateExpiryAlertSettings')->name('stock.expiring.settings');
    Route::post('stock/expiring/alerts/{alert}/acknowledge', 'App\Http\Controllers\StockController@acknowledgeExpiryAlert')->name('stock.expiring.acknowledge');
    Route::get('stock/expiring', 'App\Http\Controllers\StockController@expiring')->name('stock.expiring');
    Route::get('stock/adjust', 'App\Http\Controllers\StockController@create')->name('stock.adjust');
    Route::post('stock/adjust', 'App\Http\Controllers\StockController@store')->name('stock.adjust.store');
    Route::get('stock/transfer', 'App\Http\Controllers\StockController@transferForm')->name('stock.transfer-form');
    Route::post('stock/transfer', 'App\Http\Controllers\StockController@transfer')->name('stock.transfer');

    // Pet Shop Packages
    Route::get('pet-shop-packages', 'App\Http\Controllers\PetShopPackageController@index')->name('pet-shop-packages.index');
    Route::get('pet-shop-packages/create', 'App\Http\Controllers\PetShopPackageController@create')->name('pet-shop-packages.create');
    Route::post('pet-shop-packages', 'App\Http\Controllers\PetShopPackageController@store')->name('pet-shop-packages.store');
    Route::get('pet-shop-packages/{petShopPackage}/edit', 'App\Http\Controllers\PetShopPackageController@edit')->name('pet-shop-packages.edit');
    Route::put('pet-shop-packages/{petShopPackage}', 'App\Http\Controllers\PetShopPackageController@update')->name('pet-shop-packages.update');
    Route::delete('pet-shop-packages/{petShopPackage}', 'App\Http\Controllers\PetShopPackageController@destroy')->name('pet-shop-packages.destroy');

    // Pet Shop Subscriptions
    Route::get('pet-shop-subscriptions/{petShopSubscription}/print', 'App\Http\Controllers\PetShopSubscriptionController@print')->name('pet-shop-subscriptions.print');
    Route::get('pet-shop-subscriptions/{petShopSubscription}/pdf', 'App\Http\Controllers\PetShopSubscriptionController@pdf')->name('pet-shop-subscriptions.pdf');
    Route::get('pet-shop-subscriptions', 'App\Http\Controllers\PetShopSubscriptionController@index')->name('pet-shop-subscriptions.index');
    Route::get('pet-shop-subscriptions/create', 'App\Http\Controllers\PetShopSubscriptionController@create')->name('pet-shop-subscriptions.create');
    Route::post('pet-shop-subscriptions', 'App\Http\Controllers\PetShopSubscriptionController@store')->name('pet-shop-subscriptions.store');
    Route::get('pet-shop-subscriptions/{petShopSubscription}', 'App\Http\Controllers\PetShopSubscriptionController@show')->name('pet-shop-subscriptions.show');
    Route::post('pet-shop-subscriptions/{petShopSubscription}/schedule-sessions', 'App\Http\Controllers\PetShopSubscriptionController@scheduleSessions')->name('pet-shop-subscriptions.schedule-sessions');
    Route::post('pet-shop-subscriptions/{petShopSubscription}/cancel', 'App\Http\Controllers\PetShopSubscriptionController@cancel')->name('pet-shop-subscriptions.cancel');

    // Pet Shop Consumptions
    Route::post('pet-shop-consumptions', 'App\Http\Controllers\PetShopConsumptionController@store')->name('pet-shop-consumptions.store');

    // Suppliers
    Route::resource('suppliers', 'App\Http\Controllers\SupplierController')->names([
        'index' => 'suppliers.index',
        'create' => 'suppliers.create',
        'store' => 'suppliers.store',
        'show' => 'suppliers.show',
        'edit' => 'suppliers.edit',
        'update' => 'suppliers.update',
        'destroy' => 'suppliers.destroy',
    ]);

    // Geographic data (cities by state for cascading selects)
    Route::get('/api/cities/{stateId}', function ($stateId) {
        return \App\Models\City::where('state_id', $stateId)
            ->orderBy('name')
            ->pluck('name', 'id');
    })->name('api.cities.by-state');

    // CEP lookup (auto-fill address from zipcode)
    Route::get('/api/cep/{cep}', function ($cep) {
        $result = app(\App\Services\Cep\CepService::class)->lookup($cep);
        if (!$result) {
            return response()->json(['error' => 'CEP not found'], 404);
        }
        return response()->json($result->toArray());
    })->name('api.cep.lookup');

    // Categories
    Route::resource('categories', 'App\Http\Controllers\CategoryController')->names([
        'index' => 'categories.index',
        'create' => 'categories.create',
        'store' => 'categories.store',
        'show' => 'categories.show',
        'edit' => 'categories.edit',
        'update' => 'categories.update',
        'destroy' => 'categories.destroy',
    ]);

    // Reports
    Route::get('reports/financial', 'App\Http\Controllers\ReportController@financial')->name('reports.financial');
    Route::get('reports/export/print', 'App\Http\Controllers\ReportController@exportPrint')->name('reports.export-print');
    Route::get('reports/export/pdf', 'App\Http\Controllers\ReportController@exportPdf')->name('reports.export-pdf');
    Route::get('reports/export', 'App\Http\Controllers\ReportController@exportPdf')->name('reports.export');

    // Users (Admin)
    Route::resource('users', 'App\Http\Controllers\UserController')->names([
        'index' => 'users.index',
        'create' => 'users.create',
        'store' => 'users.store',
        'show' => 'users.show',
        'edit' => 'users.edit',
        'update' => 'users.update',
        'destroy' => 'users.destroy',
    ]);

    // Zoonotic Diseases
    Route::resource('zoonotic-diseases', 'App\Http\Controllers\ZoonoticDiseaseController')->names([
        'index' => 'zoonotic-diseases.index',
        'create' => 'zoonotic-diseases.create',
        'store' => 'zoonotic-diseases.store',
        'show' => 'zoonotic-diseases.show',
        'edit' => 'zoonotic-diseases.edit',
        'update' => 'zoonotic-diseases.update',
        'destroy' => 'zoonotic-diseases.destroy',
    ]);

    // Hospitalization
    Route::get('hospitalizations/{hospitalization}/print', 'App\Http\Controllers\HospitalizationController@print')->name('hospitalizations.print');
    Route::get('hospitalizations/{hospitalization}/pdf', 'App\Http\Controllers\HospitalizationController@pdf')->name('hospitalizations.pdf');
    Route::resource('hospitalizations', 'App\Http\Controllers\HospitalizationController')->names([
        'index' => 'hospitalizations.index',
        'create' => 'hospitalizations.create',
        'store' => 'hospitalizations.store',
        'show' => 'hospitalizations.show',
        'edit' => 'hospitalizations.edit',
        'update' => 'hospitalizations.update',
        'destroy' => 'hospitalizations.destroy',
    ]);
    Route::get('hospitalization-daily-records', 'App\Http\Controllers\HospitalizationDailyRecordController@index')
        ->name('hospitalization-daily-records.index');
    Route::get('hospitalization-daily-records/create', 'App\Http\Controllers\HospitalizationDailyRecordController@create')
        ->name('hospitalization-daily-records.create');
    Route::post('hospitalizations/{hospitalization}/daily-records', 'App\Http\Controllers\HospitalizationDailyRecordController@store')
        ->name('hospitalizations.daily-records.store');
    Route::post('hospitalization-daily-records', 'App\Http\Controllers\HospitalizationDailyRecordController@store')
        ->name('hospitalization-daily-records.store');
    Route::get('hospitalization-daily-records/{hospitalizationDailyRecord}', 'App\Http\Controllers\HospitalizationDailyRecordController@show')
        ->name('hospitalization-daily-records.show');
    Route::get('hospitalization-daily-records/{hospitalizationDailyRecord}/edit', 'App\Http\Controllers\HospitalizationDailyRecordController@edit')
        ->name('hospitalization-daily-records.edit');
    Route::put('hospitalization-daily-records/{hospitalizationDailyRecord}', 'App\Http\Controllers\HospitalizationDailyRecordController@update')
        ->name('hospitalization-daily-records.update');
    Route::delete('hospitalizations/daily-records/{dailyRecord}', 'App\Http\Controllers\HospitalizationDailyRecordController@destroy')
        ->name('hospitalizations.daily-records.destroy');
    Route::delete('hospitalization-daily-records/{hospitalizationDailyRecord}', 'App\Http\Controllers\HospitalizationDailyRecordController@destroy')
        ->name('hospitalization-daily-records.destroy');
    Route::resource('hospitalizations.fluid-therapies', 'App\Http\Controllers\HospitalizationFluidTherapyController')
        ->only(['store', 'destroy'])->names(['store' => 'hospitalizations.fluid-therapies.store', 'destroy' => 'hospitalizations.fluid-therapies.destroy']);
    Route::resource('hospitalizations.prescriptions', 'App\Http\Controllers\HospitalizationPrescriptionController')
        ->except(['index', 'show'])->names(['store' => 'hospitalizations.prescriptions.store', 'update' => 'hospitalizations.prescriptions.update', 'destroy' => 'hospitalizations.prescriptions.destroy']);

    // Execution Maps
    Route::prefix('execution-maps')->name('execution-maps.')->group(function () {
        Route::get('/', 'App\Http\Controllers\ExecutionMapController@index')
            ->name('index');
        Route::get('{hospitalization}/{date?}', 'App\Http\Controllers\ExecutionMapController@show')
            ->name('show');
    });

    // Vaccination Reminders
    Route::resource('vaccination-reminders', 'App\Http\Controllers\VaccinationReminderController')->names([
        'index' => 'vaccination-reminders.index',
        'create' => 'vaccination-reminders.create',
        'store' => 'vaccination-reminders.store',
        'show' => 'vaccination-reminders.show',
        'edit' => 'vaccination-reminders.edit',
        'update' => 'vaccination-reminders.update',
        'destroy' => 'vaccination-reminders.destroy',
    ]);
    Route::post('vaccination-reminders/{vaccinationReminder}/send', 'App\Http\Controllers\VaccinationReminderController@send')
        ->name('vaccination-reminders.send');

    // Central Automatizada de Lembretes e Notificações de Vacinação
    Route::prefix('central-vacinas')->name('vaccination-center.')->group(function () {
        Route::get('/', [\App\Http\Controllers\VaccinationCenterController::class, 'index'])->name('index');
        Route::get('preview/{vaccination}', [\App\Http\Controllers\VaccinationCenterController::class, 'preview'])->name('preview');
        Route::post('send-manual/{vaccination}', [\App\Http\Controllers\VaccinationCenterController::class, 'sendManual'])->name('send-manual');
        Route::get('preview-birthday/{pet}', [\App\Http\Controllers\VaccinationCenterController::class, 'previewBirthday'])->name('preview-birthday');
        Route::post('send-manual-birthday/{pet}', [\App\Http\Controllers\VaccinationCenterController::class, 'sendManualBirthday'])->name('send-manual-birthday');
        Route::get('preview-grooming/{appointment}', [\App\Http\Controllers\VaccinationCenterController::class, 'previewGrooming'])->name('preview-grooming');
        Route::post('send-manual-grooming/{appointment}', [\App\Http\Controllers\VaccinationCenterController::class, 'sendManualGrooming'])->name('send-manual-grooming');
        Route::post('register-contact/{vaccination}', [\App\Http\Controllers\VaccinationCenterController::class, 'registerContact'])->name('register-contact');
        Route::post('manual-notify/vaccination/{vaccination}', [\App\Http\Controllers\VaccinationCenterController::class, 'markManualVaccination'])->name('manual-notify.vaccination');
        Route::post('manual-notify/appointment/{appointment}', [\App\Http\Controllers\VaccinationCenterController::class, 'markManualAppointment'])->name('manual-notify.appointment');
        Route::post('manual-notify/birthday/{pet}', [\App\Http\Controllers\VaccinationCenterController::class, 'markManualBirthday'])->name('manual-notify.birthday');
        Route::post('manual-notify/{vaccinationReminder}/undo', [\App\Http\Controllers\VaccinationCenterController::class, 'undoManualNotification'])->name('manual-notify.undo');
        Route::post('cancel-pending/{vaccination}', [\App\Http\Controllers\VaccinationCenterController::class, 'cancelPending'])->name('cancel-pending');
        Route::post('reminders/{vaccinationReminder}/reprocess', [\App\Http\Controllers\VaccinationCenterController::class, 'reprocess'])->name('reprocess');
        Route::post('tutors/{tutor}/opt-in', [\App\Http\Controllers\VaccinationCenterController::class, 'updateTutorOptIn'])->name('tutor-opt-in');
        Route::put('settings', [\App\Http\Controllers\VaccinationCenterController::class, 'updateSettings'])->name('settings.update');
        Route::put('meta-templates', [\App\Http\Controllers\VaccinationCenterController::class, 'saveMetaTemplates'])->name('meta-templates.save');
        Route::post('meta-templates/export', [\App\Http\Controllers\VaccinationCenterController::class, 'exportMetaTemplates'])->name('meta-templates.export');
        Route::post('meta-templates/sync', [\App\Http\Controllers\VaccinationCenterController::class, 'syncMetaTemplates'])->name('meta-templates.sync');
        Route::post('run-now', [\App\Http\Controllers\VaccinationCenterController::class, 'runNow'])->name('run-now');
    });

    // Notification Logs
    Route::get('notification-logs', 'App\Http\Controllers\NotificationLogController@index')->name('notification-logs.index');
    Route::get('notification-logs/{notificationLog}', 'App\Http\Controllers\NotificationLogController@show')->name('notification-logs.show');
    Route::delete('notification-logs/{notificationLog}', 'App\Http\Controllers\NotificationLogController@destroy')->name('notification-logs.destroy');

    // Weight Records
    Route::get('weight-records', 'App\Http\Controllers\WeightRecordController@index')->name('weight-records.index');
    Route::get('weight-records/create', 'App\Http\Controllers\WeightRecordController@create')->name('weight-records.create');
    Route::post('weight-records', 'App\Http\Controllers\WeightRecordController@store')->name('weight-records.store');
    Route::get('weight-records/{weightRecord}', 'App\Http\Controllers\WeightRecordController@show')->name('weight-records.show');
    Route::get('weight-records/{weightRecord}/edit', 'App\Http\Controllers\WeightRecordController@edit')->name('weight-records.edit');
    Route::put('weight-records/{weightRecord}', 'App\Http\Controllers\WeightRecordController@update')->name('weight-records.update');
    Route::delete('weight-records/{weightRecord}', 'App\Http\Controllers\WeightRecordController@destroy')->name('weight-records.destroy');
    Route::get('weight-records/{pet}/chart-data', 'App\Http\Controllers\WeightRecordController@chartData')->name('weight-records.chart');

    // Treatment Plans
    Route::resource('treatment-plans', 'App\Http\Controllers\TreatmentPlanController')->names([
        'index' => 'treatment-plans.index',
        'create' => 'treatment-plans.create',
        'store' => 'treatment-plans.store',
        'show' => 'treatment-plans.show',
        'edit' => 'treatment-plans.edit',
        'update' => 'treatment-plans.update',
        'destroy' => 'treatment-plans.destroy',
    ]);
    Route::put('treatment-plans/{treatmentPlan}/approve', 'App\Http\Controllers\TreatmentPlanController@approve')->name('treatment-plans.approve');
    Route::put('treatment-plans/{treatmentPlan}/reject', 'App\Http\Controllers\TreatmentPlanController@reject')->name('treatment-plans.reject');

    // Consent Forms
    Route::post('consent-forms/render-preview', 'App\Http\Controllers\ConsentFormController@preview')->name('consent-forms.render-preview');
    Route::get('consent-forms/{consentForm}/print', 'App\Http\Controllers\ConsentFormController@print')->name('consent-forms.print');
    Route::get('consent-forms/{consentForm}/pdf', 'App\Http\Controllers\ConsentFormController@pdf')->name('consent-forms.pdf');
    Route::resource('consent-forms', 'App\Http\Controllers\ConsentFormController')->names([
        'index' => 'consent-forms.index',
        'create' => 'consent-forms.create',
        'store' => 'consent-forms.store',
        'show' => 'consent-forms.show',
        'edit' => 'consent-forms.edit',
        'update' => 'consent-forms.update',
        'destroy' => 'consent-forms.destroy',
    ]);
    Route::get('consent-forms/{consentForm}/preview', 'App\Http\Controllers\ConsentFormController@preview')->name('consent-forms.preview');

    // Consent Templates
    Route::resource('consent-templates', 'App\Http\Controllers\ConsentTemplateController')->names([
        'index' => 'consent-templates.index',
        'create' => 'consent-templates.create',
        'store' => 'consent-templates.store',
        'show' => 'consent-templates.show',
        'edit' => 'consent-templates.edit',
        'update' => 'consent-templates.update',
        'destroy' => 'consent-templates.destroy',
    ]);

    // Dental Charts
    Route::get('dental-charts/{dentalChart}/print', 'App\Http\Controllers\DentalChartController@print')->name('dental-charts.print');
    Route::get('dental-charts/{dentalChart}/pdf', 'App\Http\Controllers\DentalChartController@pdf')->name('dental-charts.pdf');
    Route::resource('dental-charts', 'App\Http\Controllers\DentalChartController')->names([
        'index' => 'dental-charts.index',
        'create' => 'dental-charts.create',
        'store' => 'dental-charts.store',
        'show' => 'dental-charts.show',
        'edit' => 'dental-charts.edit',
        'update' => 'dental-charts.update',
        'destroy' => 'dental-charts.destroy',
    ]);

    // Controlled Substances
    Route::resource('controlled-substances', 'App\Http\Controllers\ControlledSubstanceController')->names([
        'index' => 'controlled-substances.index',
        'create' => 'controlled-substances.create',
        'store' => 'controlled-substances.store',
        'show' => 'controlled-substances.show',
        'edit' => 'controlled-substances.edit',
        'update' => 'controlled-substances.update',
        'destroy' => 'controlled-substances.destroy',
    ])->whereNumber('controlled_substance');
    Route::get('controlled-substances/movements', 'App\Http\Controllers\ControlledSubstanceLogController@index')
        ->name('controlled-substance-logs.index');
    Route::get('controlled-substances/movements/create', 'App\Http\Controllers\ControlledSubstanceLogController@create')
        ->name('controlled-substance-logs.create');
    Route::post('controlled-substances/movements', 'App\Http\Controllers\ControlledSubstanceLogController@store')
        ->name('controlled-substance-logs.store');
    Route::get('controlled-substances/movements/{controlledSubstanceLog}', 'App\Http\Controllers\ControlledSubstanceLogController@show')
        ->name('controlled-substance-logs.show');
    Route::delete('controlled-substances/movements/{controlledSubstanceLog}', 'App\Http\Controllers\ControlledSubstanceLogController@destroy')
        ->name('controlled-substance-logs.destroy');

    // Anesthesia Monitoring
    Route::get('anesthesia-monitorings/{anesthesiaMonitoring}/print', 'App\Http\Controllers\AnesthesiaMonitoringController@print')->name('anesthesia-monitorings.print');
    Route::get('anesthesia-monitorings/{anesthesiaMonitoring}/pdf', 'App\Http\Controllers\AnesthesiaMonitoringController@pdf')->name('anesthesia-monitorings.pdf');
    Route::resource('anesthesia-monitorings', 'App\Http\Controllers\AnesthesiaMonitoringController')->names([
        'index' => 'anesthesia-monitorings.index',
        'create' => 'anesthesia-monitorings.create',
        'store' => 'anesthesia-monitorings.store',
        'show' => 'anesthesia-monitorings.show',
        'edit' => 'anesthesia-monitorings.edit',
        'update' => 'anesthesia-monitorings.update',
        'destroy' => 'anesthesia-monitorings.destroy',
    ]);

    // Laboratory Orders
    Route::get('laboratory-orders/{laboratoryOrder}/print', 'App\Http\Controllers\LaboratoryOrderController@print')->name('laboratory-orders.print');
    Route::get('laboratory-orders/{laboratoryOrder}/pdf', 'App\Http\Controllers\LaboratoryOrderController@pdf')->name('laboratory-orders.pdf');
    Route::resource('laboratory-orders', 'App\Http\Controllers\LaboratoryOrderController')->names([
        'index' => 'laboratory-orders.index',
        'create' => 'laboratory-orders.create',
        'store' => 'laboratory-orders.store',
        'show' => 'laboratory-orders.show',
        'edit' => 'laboratory-orders.edit',
        'update' => 'laboratory-orders.update',
        'destroy' => 'laboratory-orders.destroy',
    ]);

    // Imaging Exams
    Route::get('imaging-exams/{imagingExam}/print', 'App\Http\Controllers\ImagingExamController@print')->name('imaging-exams.print');
    Route::get('imaging-exams/{imagingExam}/pdf', 'App\Http\Controllers\ImagingExamController@pdf')->name('imaging-exams.pdf');
    Route::resource('imaging-exams', 'App\Http\Controllers\ImagingExamController')->names([
        'index' => 'imaging-exams.index',
        'create' => 'imaging-exams.create',
        'store' => 'imaging-exams.store',
        'show' => 'imaging-exams.show',
        'edit' => 'imaging-exams.edit',
        'update' => 'imaging-exams.update',
        'destroy' => 'imaging-exams.destroy',
    ]);

    // Referrals
    Route::resource('referrals', 'App\Http\Controllers\ReferralController')->names([
        'index' => 'referrals.index',
        'create' => 'referrals.create',
        'store' => 'referrals.store',
        'show' => 'referrals.show',
        'edit' => 'referrals.edit',
        'update' => 'referrals.update',
        'destroy' => 'referrals.destroy',
    ]);

    // Parasite Controls
    Route::get('parasite-controls/report/print', 'App\Http\Controllers\ParasiteControlController@reportPrint')->name('parasite-controls.report.print');
    Route::get('parasite-controls/report/pdf', 'App\Http\Controllers\ParasiteControlController@reportPdf')->name('parasite-controls.report.pdf');
    Route::get('pets/{pet}/parasite-controls/print', 'App\Http\Controllers\ParasiteControlController@petHistoryPrint')->name('pets.parasite-controls.print');
    Route::get('pets/{pet}/parasite-controls/pdf', 'App\Http\Controllers\ParasiteControlController@petHistoryPdf')->name('pets.parasite-controls.pdf');
    Route::post('parasite-controls/{parasiteControl}/confirm', 'App\Http\Controllers\ParasiteControlController@confirmApplication')->name('parasite-controls.confirm');
    Route::post('parasite-controls/{parasiteControl}/reschedule', 'App\Http\Controllers\ParasiteControlController@reschedule')->name('parasite-controls.reschedule');
    Route::post('parasite-controls/{parasiteControl}/cancel', 'App\Http\Controllers\ParasiteControlController@cancelScheduled')->name('parasite-controls.cancel');
    Route::resource('parasite-controls', 'App\Http\Controllers\ParasiteControlController')->names([
        'index' => 'parasite-controls.index',
        'create' => 'parasite-controls.create',
        'store' => 'parasite-controls.store',
        'show' => 'parasite-controls.show',
        'edit' => 'parasite-controls.edit',
        'update' => 'parasite-controls.update',
        'destroy' => 'parasite-controls.destroy',
    ]);

    // Vaccine Protocols
    Route::get('vaccine-protocols/print', 'App\Http\Controllers\VaccineProtocolController@print')->name('vaccine-protocols.print');
    Route::get('vaccine-protocols/pdf', 'App\Http\Controllers\VaccineProtocolController@pdf')->name('vaccine-protocols.pdf');
    Route::resource('vaccine-protocols', 'App\Http\Controllers\VaccineProtocolController')->names([
        'index' => 'vaccine-protocols.index',
        'create' => 'vaccine-protocols.create',
        'store' => 'vaccine-protocols.store',
        'show' => 'vaccine-protocols.show',
        'edit' => 'vaccine-protocols.edit',
        'update' => 'vaccine-protocols.update',
        'destroy' => 'vaccine-protocols.destroy',
    ]);

    // Branches (Multi-unit)
    Route::resource('branches', 'App\Http\Controllers\BranchController')->names([
        'index' => 'branches.index',
        'create' => 'branches.create',
        'store' => 'branches.store',
        'show' => 'branches.show',
        'edit' => 'branches.edit',
        'update' => 'branches.update',
        'destroy' => 'branches.destroy',
    ]);

    // Payment Gateways
    Route::resource('payment-gateways', 'App\Http\Controllers\PaymentGatewayController')->names([
        'index' => 'payment-gateways.index',
        'create' => 'payment-gateways.create',
        'store' => 'payment-gateways.store',
        'show' => 'payment-gateways.show',
        'edit' => 'payment-gateways.edit',
        'update' => 'payment-gateways.update',
        'destroy' => 'payment-gateways.destroy',
    ]);
    Route::get('payment-gateways/{paymentGateway}/mp-devices', 'App\Http\Controllers\PaymentGatewayController@listMpDevices')->name('payment-gateways.mp-devices');

    // Lab Equipment Integrations
    Route::resource('lab-equipment-integrations', 'App\Http\Controllers\LabEquipmentIntegrationController')->names([
        'index' => 'lab-equipment-integrations.index',
        'create' => 'lab-equipment-integrations.create',
        'store' => 'lab-equipment-integrations.store',
        'show' => 'lab-equipment-integrations.show',
        'edit' => 'lab-equipment-integrations.edit',
        'update' => 'lab-equipment-integrations.update',
        'destroy' => 'lab-equipment-integrations.destroy',
    ]);

    // Mobile
    Route::prefix('m')->name('mobile.')->group(function () {
        Route::get('/', function () { return view('mobile.index'); })->name('index');
        Route::get('/triage', function () { return view('mobile.triage'); })->name('triage');
        Route::get('/prescriptions', function () { return view('mobile.prescriptions'); })->name('prescriptions');
        Route::get('/records', function () { return view('mobile.records'); })->name('records');
    });

    // Purchase Orders
    Route::prefix('purchase-orders')->name('purchase-orders.')->group(function () {
        Route::get('/', 'App\Http\Controllers\PurchaseOrderController@index')->name('index');
        Route::get('/create', 'App\Http\Controllers\PurchaseOrderController@create')->name('create');
        Route::post('/', 'App\Http\Controllers\PurchaseOrderController@store')->name('store');
        Route::get('/{purchaseOrder}/print', 'App\Http\Controllers\PurchaseOrderController@print')->name('print');
        Route::get('/{purchaseOrder}/pdf', 'App\Http\Controllers\PurchaseOrderController@pdf')->name('pdf');
        Route::get('/{purchaseOrder}', 'App\Http\Controllers\PurchaseOrderController@show')->name('show');
        Route::get('/{purchaseOrder}/edit', 'App\Http\Controllers\PurchaseOrderController@edit')->name('edit');
        Route::put('/{purchaseOrder}', 'App\Http\Controllers\PurchaseOrderController@update')->name('update');
        Route::delete('/{purchaseOrder}', 'App\Http\Controllers\PurchaseOrderController@destroy')->name('destroy');
        Route::post('/{purchaseOrder}/order', 'App\Http\Controllers\PurchaseOrderController@order')->name('order');
        Route::post('/{purchaseOrder}/receive', 'App\Http\Controllers\PurchaseOrderController@receive')->name('receive');
    });

    // Scanner Operacional (Etapa 4)
    Route::get('scanner', [\App\Http\Controllers\ScannerController::class, 'index'])->name('scanner.index');
    Route::get('scanner/lookup', [\App\Http\Controllers\ScannerController::class, 'lookup'])->name('scanner.lookup');

    // Kennel Map
    Route::get('boardings/kennel-map', 'App\Http\Controllers\BoardingController@kennelMap')->name('boardings.kennel-map');
    Route::post('boardings/{boarding}/assign-kennel', 'App\Http\Controllers\BoardingController@assignKennel')->name('boardings.assign-kennel');

    // Pet Death Records
    Route::resource('pet-death-records', 'App\Http\Controllers\PetDeathRecordController')->names([
        'index' => 'pet-death-records.index',
        'create' => 'pet-death-records.create',
        'store' => 'pet-death-records.store',
        'show' => 'pet-death-records.show',
        'edit' => 'pet-death-records.edit',
        'update' => 'pet-death-records.update',
        'destroy' => 'pet-death-records.destroy',
    ]);

    // Grooming Templates
    Route::resource('grooming-templates', 'App\Http\Controllers\GroomingTemplateController')->names([
        'index' => 'grooming-templates.index',
        'create' => 'grooming-templates.create',
        'store' => 'grooming-templates.store',
        'show' => 'grooming-templates.show',
        'edit' => 'grooming-templates.edit',
        'update' => 'grooming-templates.update',
        'destroy' => 'grooming-templates.destroy',
    ]);

    // Therapy Sessions
    Route::resource('therapy-sessions', 'App\Http\Controllers\TherapySessionController')->names([
        'index' => 'therapy-sessions.index',
        'create' => 'therapy-sessions.create',
        'store' => 'therapy-sessions.store',
        'show' => 'therapy-sessions.show',
        'edit' => 'therapy-sessions.edit',
        'update' => 'therapy-sessions.update',
        'destroy' => 'therapy-sessions.destroy',
    ]);

    // Breed Defaults
    Route::resource('breed-defaults', 'App\Http\Controllers\BreedDefaultController')->names([
        'index' => 'breed-defaults.index',
        'create' => 'breed-defaults.create',
        'store' => 'breed-defaults.store',
        'show' => 'breed-defaults.show',
        'edit' => 'breed-defaults.edit',
        'update' => 'breed-defaults.update',
        'destroy' => 'breed-defaults.destroy',
    ]);

    // Vaccination Certificate
    Route::get('vaccinations/{pet}/certificate', 'App\Http\Controllers\VaccinationController@certificate')->name('vaccinations.certificate');

    // Drug Formulary
    Route::resource('drug-formulary', 'App\Http\Controllers\DrugFormularyController')->names([
        'index' => 'drug-formulary.index',
        'create' => 'drug-formulary.create',
        'store' => 'drug-formulary.store',
        'edit' => 'drug-formulary.edit',
        'update' => 'drug-formulary.update',
        'destroy' => 'drug-formulary.destroy',
    ]);
    Route::post('drug-formulary/calculate', 'App\Http\Controllers\DrugFormularyController@calculate')->name('drug-formulary.calculate');

    // Tutor Communication History
    Route::get('tutors/{tutor}/communication', 'App\Http\Controllers\TutorController@communication')->name('tutors.communication');

    // Prescription Print & PDF
    Route::get('prescriptions/{prescription}/print', 'App\Http\Controllers\PrescriptionController@print')->name('prescriptions.print');
    Route::get('prescriptions/{prescription}/pdf', 'App\Http\Controllers\PrescriptionController@pdf')->name('prescriptions.pdf');

    // Staff Schedules (on-call-calendar must be before resource to avoid matching show route)
    Route::get('staff-schedules/print', 'App\Http\Controllers\StaffScheduleController@print')->name('staff-schedules.print');
    Route::get('staff-schedules/pdf', 'App\Http\Controllers\StaffScheduleController@pdf')->name('staff-schedules.pdf');
    Route::get('staff-schedules/on-call-calendar', 'App\Http\Controllers\StaffScheduleController@onCallCalendar')->name('staff-schedules.on-call-calendar');
    Route::get('staff-schedules/vet-shifts', 'App\Http\Controllers\StaffScheduleController@vetShifts')->name('staff-schedules.vet-shifts');
    Route::resource('staff-schedules', 'App\Http\Controllers\StaffScheduleController')->names([
        'index' => 'staff-schedules.index',
        'create' => 'staff-schedules.create',
        'store' => 'staff-schedules.store',
        'edit' => 'staff-schedules.edit',
        'update' => 'staff-schedules.update',
        'destroy' => 'staff-schedules.destroy',
    ]);
    Route::get('staff-time-off/print', 'App\Http\Controllers\StaffScheduleController@timeOffPrint')->name('staff-schedules.time-off.print');
    Route::get('staff-time-off/pdf', 'App\Http\Controllers\StaffScheduleController@timeOffPdf')->name('staff-schedules.time-off.pdf');
    Route::get('staff-time-off', 'App\Http\Controllers\StaffScheduleController@timeOff')->name('staff-schedules.time-off');
    Route::post('staff-time-off', 'App\Http\Controllers\StaffScheduleController@storeTimeOff')->name('staff-schedules.time-off.store');
    Route::post('staff-time-off/{staffTimeOff}/approve', 'App\Http\Controllers\StaffScheduleController@approveTimeOff')->name('staff-time-off.approve');
    Route::post('staff-time-off/{staffTimeOff}/reject', 'App\Http\Controllers\StaffScheduleController@rejectTimeOff')->name('staff-time-off.reject');

    // Audit Logs
    Route::resource('audit-logs', 'App\Http\Controllers\AuditLogController')->names([
        'index' => 'audit-logs.index',
        'show' => 'audit-logs.show',
    ])->only(['index', 'show']);

    // ANVISA Reports
    Route::get('controlled-substances/reports/monthly/print', 'App\Http\Controllers\ControlledSubstanceController@reportMonthlyPrint')->name('controlled-substances.reports.monthly.print');
    Route::get('controlled-substances/reports/monthly/pdf', 'App\Http\Controllers\ControlledSubstanceController@reportMonthlyPdf')->name('controlled-substances.reports.monthly.pdf');
    Route::get('controlled-substances/reports/monthly', 'App\Http\Controllers\ControlledSubstanceController@reportMonthly')->name('controlled-substances.reports.monthly');
    Route::get('controlled-substances/reports/annual', 'App\Http\Controllers\ControlledSubstanceController@reportAnnual')->name('controlled-substances.reports.annual');
    Route::get('controlled-substances/reports/export-csv', 'App\Http\Controllers\ControlledSubstanceController@exportCsv')->name('controlled-substances.reports.export-csv');

    // Database Backups & Restore
    Route::get('backups', 'App\Http\Controllers\BackupController@index')->name('backups.index');
    Route::match(['get', 'post'], 'backups/create', 'App\Http\Controllers\BackupController@create')->name('backups.create');
    Route::post('backups/run', 'App\Http\Controllers\BackupController@create')->name('backups.run');
    Route::put('backups/settings', 'App\Http\Controllers\BackupController@updateSettings')->name('backups.settings');
    Route::post('backups/test-destination', 'App\Http\Controllers\BackupController@testDestination')->name('backups.test-destination');
    Route::post('backups/restore', 'App\Http\Controllers\BackupController@restore')->name('backups.restore');
    Route::post('backups/cleanup', 'App\Http\Controllers\BackupController@cleanup')->name('backups.cleanup');
    Route::get('backups/{filename}/download', 'App\Http\Controllers\BackupController@download')->name('backups.download');
    Route::delete('backups/{filename}', 'App\Http\Controllers\BackupController@destroy')->name('backups.destroy');

    // Boarding / Grooming
    Route::get('boardings/{boarding}/print', 'App\Http\Controllers\BoardingController@print')->name('boardings.print');
    Route::get('boardings/{boarding}/pdf', 'App\Http\Controllers\BoardingController@pdf')->name('boardings.pdf');
    Route::resource('boardings', 'App\Http\Controllers\BoardingController')->names([
        'index' => 'boardings.index',
        'create' => 'boardings.create',
        'store' => 'boardings.store',
        'show' => 'boardings.show',
        'edit' => 'boardings.edit',
        'update' => 'boardings.update',
        'destroy' => 'boardings.destroy',
    ]);
    Route::post('boardings/{boarding}/checkout', 'App\Http\Controllers\BoardingController@checkout')->name('boardings.checkout');
    Route::post('boardings/{boarding}/cancel', 'App\Http\Controllers\BoardingController@cancel')->name('boardings.cancel');
    Route::post('boardings/{boarding}/tasks', 'App\Http\Controllers\BoardingController@storeTask')->name('boardings.tasks.store');
    Route::post('boardings/{boarding}/tasks/{task}/complete', 'App\Http\Controllers\BoardingController@completeTask')->name('boardings.tasks.complete');
    Route::delete('boardings/{boarding}/tasks/{task}', 'App\Http\Controllers\BoardingController@destroyTask')->name('boardings.tasks.destroy');
    Route::get('boardings-active', 'App\Http\Controllers\BoardingController@active')->name('boardings.active');

    // Drug Interactions
    Route::resource('drug-interactions', 'App\Http\Controllers\DrugInteractionController')->names([
        'index' => 'drug-interactions.index',
        'create' => 'drug-interactions.create',
        'store' => 'drug-interactions.store',
        'show' => 'drug-interactions.show',
        'edit' => 'drug-interactions.edit',
        'update' => 'drug-interactions.update',
        'destroy' => 'drug-interactions.destroy',
    ]);
    Route::post('drug-interactions/check', 'App\Http\Controllers\DrugInteractionController@checkApi')->name('drug-interactions.check');

    // Clinical Report Templates
    Route::resource('clinical-report-templates', 'App\Http\Controllers\ClinicalReportTemplateController')->names([
        'index' => 'clinical-report-templates.index',
        'create' => 'clinical-report-templates.create',
        'store' => 'clinical-report-templates.store',
        'show' => 'clinical-report-templates.show',
        'edit' => 'clinical-report-templates.edit',
        'update' => 'clinical-report-templates.update',
        'destroy' => 'clinical-report-templates.destroy',
    ]);

    // Health Certificates
    Route::resource('health-certificates', 'App\Http\Controllers\HealthCertificateController')->names([
        'index' => 'health-certificates.index',
        'create' => 'health-certificates.create',
        'store' => 'health-certificates.store',
        'show' => 'health-certificates.show',
        'edit' => 'health-certificates.edit',
        'update' => 'health-certificates.update',
        'destroy' => 'health-certificates.destroy',
    ]);
    Route::get('health-certificates/{healthCertificate}/print', 'App\Http\Controllers\HealthCertificateController@print')->name('health-certificates.print');
    Route::get('health-certificates/{healthCertificate}/pdf', 'App\Http\Controllers\HealthCertificateController@pdf')->name('health-certificates.pdf');
    Route::get('health-certificates/{healthCertificate}/cvi-pdf', 'App\Http\Controllers\HealthCertificateController@downloadCviPdf')->name('health-certificates.cvi-pdf');

    // Roles (Admin)
    Route::resource('roles', 'App\Http\Controllers\RoleController')->names([
        'index' => 'roles.index',
        'create' => 'roles.create',
        'store' => 'roles.store',
        'show' => 'roles.show',
        'edit' => 'roles.edit',
        'update' => 'roles.update',
        'destroy' => 'roles.destroy',
    ]);

    // HR - Departments
    Route::resource('departments', 'App\Http\Controllers\DepartmentController')->names([
        'index' => 'departments.index',
        'create' => 'departments.create',
        'store' => 'departments.store',
        'show' => 'departments.show',
        'edit' => 'departments.edit',
        'update' => 'departments.update',
        'destroy' => 'departments.destroy',
    ]);

    // HR - Positions
    Route::resource('positions', 'App\Http\Controllers\PositionController')->names([
        'index' => 'positions.index',
        'create' => 'positions.create',
        'store' => 'positions.store',
        'show' => 'positions.show',
        'edit' => 'positions.edit',
        'update' => 'positions.update',
        'destroy' => 'positions.destroy',
    ]);

    // HR - Employees
    Route::resource('employees', 'App\Http\Controllers\EmployeeController')->names([
        'index' => 'employees.index',
        'create' => 'employees.create',
        'store' => 'employees.store',
        'edit' => 'employees.edit',
        'update' => 'employees.update',
        'show' => 'employees.show',
    ]);

    // Pre-Anesthetic Evaluations
    Route::resource('pre-anesthetic-evaluations', 'App\Http\Controllers\PreAnestheticEvaluationController')->names([
        'index' => 'pre-anesthetic-evaluations.index',
        'create' => 'pre-anesthetic-evaluations.create',
        'store' => 'pre-anesthetic-evaluations.store',
        'show' => 'pre-anesthetic-evaluations.show',
        'edit' => 'pre-anesthetic-evaluations.edit',
        'update' => 'pre-anesthetic-evaluations.update',
        'destroy' => 'pre-anesthetic-evaluations.destroy',
    ]);

    // Diet Plans
    Route::resource('diet-plans', 'App\Http\Controllers\DietPlanController')->names([
        'index' => 'diet-plans.index',
        'create' => 'diet-plans.create',
        'store' => 'diet-plans.store',
        'show' => 'diet-plans.show',
        'edit' => 'diet-plans.edit',
        'update' => 'diet-plans.update',
        'destroy' => 'diet-plans.destroy',
    ]);

    // Convenio Claims
    Route::resource('convenio-claims', 'App\Http\Controllers\ConvenioClaimController')->names([
        'index' => 'convenio-claims.index',
        'create' => 'convenio-claims.create',
        'store' => 'convenio-claims.store',
        'show' => 'convenio-claims.show',
        'edit' => 'convenio-claims.edit',
        'update' => 'convenio-claims.update',
        'destroy' => 'convenio-claims.destroy',
    ]);

    // Triage
    Route::resource('triage', 'App\Http\Controllers\TriageRecordController')->names([
        'index' => 'triage.index',
        'create' => 'triage.create',
        'store' => 'triage.store',
        'show' => 'triage.show',
        'edit' => 'triage.edit',
        'update' => 'triage.update',
        'destroy' => 'triage.destroy',
    ]);

    // Emergency Protocols
    Route::resource('emergency-protocols', 'App\Http\Controllers\EmergencyProtocolController')->names([
        'index' => 'emergency-protocols.index',
        'create' => 'emergency-protocols.create',
        'store' => 'emergency-protocols.store',
        'show' => 'emergency-protocols.show',
        'edit' => 'emergency-protocols.edit',
        'update' => 'emergency-protocols.update',
        'destroy' => 'emergency-protocols.destroy',
    ]);

    // Grooming Board & Orders
    Route::get('grooming-board/print', 'App\Http\Controllers\GroomingBoardController@printDay')->name('grooming-board.print');
    Route::get('grooming-board/pdf', 'App\Http\Controllers\GroomingBoardController@pdfDay')->name('grooming-board.pdf');
    Route::get('grooming/{appointment}/order/print', 'App\Http\Controllers\GroomingBoardController@printOrder')->name('grooming.order.print');
    Route::get('grooming/{appointment}/order/pdf', 'App\Http\Controllers\GroomingBoardController@pdfOrder')->name('grooming.order.pdf');
    Route::get('grooming-board', 'App\Http\Controllers\GroomingBoardController@index')->name('grooming-board.index');
    Route::post('grooming-board/{appointment}/status', 'App\Http\Controllers\GroomingBoardController@updateStatus')->name('grooming-board.update-status');

    // PDV (Ponto de Venda) e Caixa Operacional
    Route::get('pdv', 'App\Http\Controllers\PdvController@index')->name('pdv.index');
    Route::get('pdv/catalog', 'App\Http\Controllers\PdvController@catalog')->name('pdv.catalog');
    Route::get('pdv/search', 'App\Http\Controllers\PdvController@search')->name('pdv.search');
    Route::get('pdv/service-tiers/{service}', 'App\Http\Controllers\PdvController@serviceTiers')->name('pdv.service-tiers');
    Route::post('pdv/checkout', 'App\Http\Controllers\PdvController@checkout')->name('pdv.checkout');

    Route::prefix('caixa')->name('cash-sessions.')->group(function () {
        Route::get('/', [\App\Http\Controllers\CashSessionController::class, 'index'])->name('index');
        Route::post('/registrar-terminal', [\App\Http\Controllers\CashSessionController::class, 'storeRegister'])->name('registers.store');
        Route::post('/abrir', [\App\Http\Controllers\CashSessionController::class, 'open'])->name('open');
        Route::get('/{cashSession}', [\App\Http\Controllers\CashSessionController::class, 'show'])->name('show');
        Route::post('/{cashSession}/suprimento', [\App\Http\Controllers\CashSessionController::class, 'supply'])->name('supply');
        Route::post('/{cashSession}/sangria', [\App\Http\Controllers\CashSessionController::class, 'bleed'])->name('bleed');
        Route::post('/{cashSession}/fechar', [\App\Http\Controllers\CashSessionController::class, 'close'])->name('close');
        Route::get('/{cashSession}/relatorio', [\App\Http\Controllers\CashSessionController::class, 'report'])->name('report');
        Route::get('/{cashSession}/pdf', [\App\Http\Controllers\CashSessionController::class, 'pdf'])->name('pdf');
    });

    // Pedidos Online via WhatsApp (Painel Administrativo)
    Route::prefix('pedidos-online')->middleware('can:financeiro')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\OnlineOrderController::class, 'index'])->name('online-orders.index');
        Route::get('/poll', [\App\Http\Controllers\Admin\OnlineOrderController::class, 'poll'])->name('online-orders.poll');
        Route::get('/buscar-tutores', [\App\Http\Controllers\Admin\OnlineOrderController::class, 'searchTutors'])->name('online-orders.search-tutors');
        Route::post('/gerar-link', [\App\Http\Controllers\Admin\OnlineOrderController::class, 'generateLink'])->name('online-orders.generate-link');

        Route::middleware('can:configuracoes')->group(function () {
            Route::get('/configuracoes', [\App\Http\Controllers\Admin\OnlineOrderController::class, 'settings'])->name('online-orders.settings');
            Route::put('/configuracoes', [\App\Http\Controllers\Admin\OnlineOrderController::class, 'updateSettings'])->name('online-orders.settings.update');
        });

        Route::get('/{onlineOrder}', [\App\Http\Controllers\Admin\OnlineOrderController::class, 'show'])->name('online-orders.show');
        Route::post('/{onlineOrder}/aprovar-entrega', [\App\Http\Controllers\Admin\OnlineOrderController::class, 'approveDelivery'])->name('online-orders.approve-delivery');
        Route::post('/{onlineOrder}/rejeitar-entrega', [\App\Http\Controllers\Admin\OnlineOrderController::class, 'rejectDelivery'])->name('online-orders.reject-delivery');
        Route::post('/{onlineOrder}/status', [\App\Http\Controllers\Admin\OnlineOrderController::class, 'transition'])->name('online-orders.transition');
        Route::post('/{onlineOrder}/regularizar-atrasado', [\App\Http\Controllers\Admin\OnlineOrderController::class, 'regularizeLate'])->name('online-orders.regularize-late');
        Route::post('/{onlineOrder}/estornar-atrasado', [\App\Http\Controllers\Admin\OnlineOrderController::class, 'refundLate'])->name('online-orders.refund-late');
    });

    // Táxi Pet (Pet Transport)
    Route::get('pet-transports/{petTransport}/print', 'App\Http\Controllers\PetTransportController@print')->name('pet-transports.print');
    Route::get('pet-transports/{petTransport}/pdf', 'App\Http\Controllers\PetTransportController@pdf')->name('pet-transports.pdf');
    Route::resource('pet-transports', 'App\Http\Controllers\PetTransportController')->names([
        'index'   => 'pet-transports.index',
        'create'  => 'pet-transports.create',
        'store'   => 'pet-transports.store',
        'show'    => 'pet-transports.show',
        'edit'    => 'pet-transports.edit',
        'update'  => 'pet-transports.update',
        'destroy' => 'pet-transports.destroy',
    ]);
    Route::post('pet-transports/{petTransport}/status', 'App\Http\Controllers\PetTransportController@updateStatus')->name('pet-transports.update-status');

    // Corporate Dashboard
    Route::get('corporate-dashboard', 'App\Http\Controllers\CorporateDashboardController@index')->name('corporate-dashboard.index');

    // System Update
    Route::get('system-update', 'App\Http\Controllers\SystemUpdateController@index')->name('system-update.index');
    Route::post('system-update/token', 'App\Http\Controllers\SystemUpdateController@token')->name('system-update.token');
    Route::get('system-update/check', 'App\Http\Controllers\SystemUpdateController@check')->name('system-update.check');
    Route::post('system-update/apply', 'App\Http\Controllers\SystemUpdateController@apply')->name('system-update.apply');
    Route::post('system-update/license', 'App\Http\Controllers\SystemUpdateController@license')->name('system-update.license');
    Route::get('system-update/history', 'App\Http\Controllers\SystemUpdateController@history')->name('system-update.history');

    // Documentation
    Route::get('docs', 'App\Http\Controllers\DocController@index')->name('docs.index');
    Route::get('docs/{section}', 'App\Http\Controllers\DocController@show')->name('docs.show');
    Route::get('docs/{section}/{page}', 'App\Http\Controllers\DocController@show')->name('docs.page');


    // LLM / IA Diagnóstica
    Route::get('llm/config', 'App\Http\Controllers\LlmConfigController@edit')->name('llm.config')->middleware('can:configuracoes.llm');
    Route::put('llm/config', 'App\Http\Controllers\LlmConfigController@update')->name('llm.config.update')->middleware('can:configuracoes.llm');

    // Branding / Personalização e Assistente de Configuração Inicial
    Route::prefix('configuracoes')->group(function () {
        Route::get('assistente-inicial', [\App\Http\Controllers\SetupWizardController::class, 'index'])->name('setup-wizard.index');
        Route::post('assistente-inicial/ambiente', [\App\Http\Controllers\SetupWizardController::class, 'saveEnvironment'])->name('setup-wizard.save-environment');
        Route::post('assistente-inicial/agendador-windows', [\App\Http\Controllers\SetupWizardController::class, 'installScheduler'])->name('setup-wizard.install-scheduler');
        Route::post('assistente-inicial/whatsapp', [\App\Http\Controllers\SetupWizardController::class, 'saveWhatsApp'])->name('setup-wizard.save-whatsapp');
        Route::post('assistente-inicial/pix-gateway', [\App\Http\Controllers\SetupWizardController::class, 'savePixGateway'])->name('setup-wizard.save-pix-gateway');
        Route::post('assistente-inicial/pedidos-online', [\App\Http\Controllers\SetupWizardController::class, 'saveOnlineOrders'])->name('setup-wizard.save-online-orders');
        Route::post('assistente-inicial/catalogo-online', [\App\Http\Controllers\SetupWizardController::class, 'saveOnlineCatalog'])->name('setup-wizard.save-online-catalog');
        Route::post('assistente-inicial/terminal', [\App\Http\Controllers\SetupWizardController::class, 'saveTerminal'])->name('setup-wizard.save-terminal');

        Route::get('branding', 'App\Http\Controllers\BrandingController@index')->name('configuracoes.branding.index');
        Route::put('branding', 'App\Http\Controllers\BrandingController@update')->name('configuracoes.branding.update');

        Route::get('notificacoes', 'App\Http\Controllers\NotificationConfigController@index')->name('configuracoes.notificacoes.index');
        Route::put('notificacoes', 'App\Http\Controllers\NotificationConfigController@update')->name('configuracoes.notificacoes.update');
        Route::get('notificacoes/ajuda-whatsapp-pdf', 'App\Http\Controllers\NotificationConfigController@helpWhatsAppPdf')->name('configuracoes.notificacoes.ajuda-whatsapp-pdf');
        Route::get('notificacoes/myzap/status', [\App\Http\Controllers\MyZapController::class, 'status'])->name('configuracoes.notificacoes.myzap.status');
        Route::post('notificacoes/myzap/conectar', [\App\Http\Controllers\MyZapController::class, 'conectar'])->name('configuracoes.notificacoes.myzap.conectar');
        Route::post('notificacoes/myzap/desconectar', [\App\Http\Controllers\MyZapController::class, 'desconectar'])->name('configuracoes.notificacoes.myzap.desconectar');
    });
});

// Digital signature verification (public, rate-limited)
Route::get('verify/{model}/{id}', 'App\Http\Controllers\SignatureVerifyController@verify')
    ->name('signature.verify')
    ->middleware('throttle:30,1');

// Insurance claim webhook (external callback, no auth)
Route::post('api/insurance/webhook/{provider}', [\App\Http\Controllers\InsuranceWebhookController::class, 'handle'])
    ->name('insurance.webhook')
    ->withoutMiddleware([\App\Http\Middleware\VerifyCsrfToken::class])
    ->middleware('throttle:60,1');

// WhatsApp status webhook (delivery/read confirmations from Z-API, Cloud API, Twilio)
Route::post('api/whatsapp/webhook/{provider}', [\App\Http\Controllers\WhatsAppWebhookController::class, 'handle'])
    ->name('whatsapp.webhook')
    ->withoutMiddleware([\App\Http\Middleware\VerifyCsrfToken::class])
    ->middleware('throttle:120,1');

// Loja Pública Integrada (catálogo navegável + carrinho híbrido) & Pedidos Online via WhatsApp (token criptográfico)
Route::prefix('loja')->middleware('throttle:60,1')->group(function () {
    Route::get('/', [\App\Http\Controllers\Public\PublicStoreController::class, 'index'])->name('public.store.index');
    Route::get('/produto/{product}', [\App\Http\Controllers\Public\PublicStoreController::class, 'showProduct'])
        ->whereNumber('product')
        ->name('public.store.product');
    Route::get('/carrinho', [\App\Http\Controllers\Public\PublicStoreController::class, 'cart'])->name('public.store.cart');
    Route::post('/carrinho/itens', [\App\Http\Controllers\Public\PublicStoreController::class, 'addToCart'])
        ->middleware('throttle:30,1')
        ->name('public.store.cart.add');
    Route::patch('/carrinho/itens/{key}', [\App\Http\Controllers\Public\PublicStoreController::class, 'updateCartItem'])
        ->name('public.store.cart.update');
    Route::delete('/carrinho/itens/{key}', [\App\Http\Controllers\Public\PublicStoreController::class, 'removeCartItem'])
        ->name('public.store.cart.remove');
    Route::post('/carrinho/finalizar', [\App\Http\Controllers\Public\PublicStoreController::class, 'proceedToCheckout'])
        ->middleware('throttle:20,1')
        ->name('public.store.cart.checkout');

    Route::get('/identificar', [\App\Http\Controllers\Public\OnlineStoreController::class, 'identifyForm'])->name('online-store.identify');
    Route::post('/identificar', [\App\Http\Controllers\Public\OnlineStoreController::class, 'identify'])->name('online-store.identify.submit')->middleware('throttle:15,1');

    Route::get('/pedido/{orderToken}', [\App\Http\Controllers\Public\OnlineStoreController::class, 'showOrder'])->name('online-store.order.show');
    Route::get('/pedido/{orderToken}/status', [\App\Http\Controllers\Public\OnlineStoreController::class, 'orderStatusJson'])->name('online-store.order.status');

    Route::get('/{token}', [\App\Http\Controllers\Public\OnlineStoreController::class, 'show'])->name('online-store.show');
    Route::get('/{token}/catalogo', [\App\Http\Controllers\Public\OnlineStoreController::class, 'catalogJson'])->name('online-store.catalog');
    Route::get('/{token}/horarios', [\App\Http\Controllers\Public\OnlineStoreController::class, 'slotsJson'])->name('online-store.slots');
    Route::post('/{token}/checkout', [\App\Http\Controllers\Public\OnlineStoreController::class, 'checkout'])->name('online-store.checkout')->middleware('throttle:20,1');
});

