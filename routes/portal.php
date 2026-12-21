<?php

use App\Http\Controllers\Portal\Auth\OtpLoginController;
use App\Http\Controllers\Portal\DashboardController;
use App\Http\Controllers\Portal\PetController;
use App\Http\Controllers\Portal\AppointmentController;
use App\Http\Controllers\Portal\InvoiceController;
use App\Http\Controllers\Portal\MedicalRecordController;
use App\Http\Controllers\Portal\ExamController;
use App\Http\Controllers\Portal\PrescriptionController;
use App\Http\Controllers\Portal\DocumentController;
use App\Http\Controllers\Portal\StoreController;
use App\Http\Controllers\Portal\OrderController;
use App\Http\Controllers\Portal\NotificationController;
use App\Http\Controllers\Portal\AccountController;
use App\Http\Controllers\Portal\DocController;
use App\Http\Middleware\PortalNoStoreHeaders;
use App\Http\Middleware\RestoreTutorPortalSession;
use Illuminate\Support\Facades\Route;

Route::middleware([PortalNoStoreHeaders::class])->group(function () {
Route::redirect('/', '/portal/login')->name('portal.home');

Route::get('login', [OtpLoginController::class, 'create'])
    ->middleware(RestoreTutorPortalSession::class)
    ->name('portal.login');
Route::post('login/code', [OtpLoginController::class, 'requestCode'])->middleware('throttle:30,1')->name('portal.login.code');
Route::post('login/verify', [OtpLoginController::class, 'verify'])->middleware('throttle:30,1')->name('portal.login.verify');
Route::redirect('register', '/portal/login')->name('portal.register');
Route::redirect('forgot-password', '/portal/login')->name('portal.password.request');
Route::redirect('reset-password', '/portal/login')->name('portal.password.reset');

// Documentation diagrams — slug sem extensão para nginx não interceptar
Route::get('docs/imagem/{slug}', function (string $slug) {
    $slug = basename($slug);
    $path = storage_path("docs/diagrams/{$slug}.svg");
    if (!file_exists($path)) {
        abort(404);
    }
    return response()->file($path, ['Content-Type' => 'image/svg+xml']);
})->name('portal.docs.diagrams');

Route::middleware([RestoreTutorPortalSession::class, 'auth:tutor'])->group(function () {
    Route::post('logout', [OtpLoginController::class, 'destroy'])->name('portal.logout');

    Route::get('dashboard', [DashboardController::class, 'index'])->name('portal.dashboard');

    Route::get('pets', [PetController::class, 'index'])->name('portal.pets.index');
    Route::get('pets/create', [PetController::class, 'create'])->name('portal.pets.create');
    Route::post('pets', [PetController::class, 'store'])->name('portal.pets.store');
    Route::get('pets/{id}', [PetController::class, 'show'])->name('portal.pets.show');
    Route::get('pets/{id}/edit', [PetController::class, 'edit'])->name('portal.pets.edit');
    Route::put('pets/{id}', [PetController::class, 'update'])->name('portal.pets.update');
    Route::post('pets/{id}/deactivate', [PetController::class, 'deactivate'])->name('portal.pets.deactivate');
    Route::post('pets/{id}/reactivate', [PetController::class, 'reactivate'])->name('portal.pets.reactivate');
    Route::get('pets/{id}/photo', [PetController::class, 'photo'])->name('portal.pets.photo');
    Route::get('pets/{id}/saude', [PetController::class, 'health'])->name('portal.pets.health');

    Route::get('appointments', [AppointmentController::class, 'index'])->name('portal.appointments.index');
    Route::get('appointments/create', [AppointmentController::class, 'create'])->name('portal.appointments.create');
    Route::get('appointments/{id}', [AppointmentController::class, 'show'])->name('portal.appointments.show');
    Route::post('appointments', [AppointmentController::class, 'store'])->name('portal.appointments.store');
    Route::post('appointments/{id}/confirm', [AppointmentController::class, 'confirm'])->name('portal.appointments.confirm');
    Route::post('appointments/{id}/reschedule', [AppointmentController::class, 'reschedule'])->name('portal.appointments.reschedule');
    Route::post('appointments/{id}/cancel', [AppointmentController::class, 'cancel'])->name('portal.appointments.cancel');

    Route::get('vet-availability/available-vets', [\App\Http\Controllers\Portal\VetAvailabilityController::class, 'availableVets'])->name('portal.vet-availability.available-vets');
    Route::get('vet-availability/vet-slots', [\App\Http\Controllers\Portal\VetAvailabilityController::class, 'vetSlots'])->name('portal.vet-availability.vet-slots');
    Route::get('vet-availability/vet-dates', [\App\Http\Controllers\Portal\VetAvailabilityController::class, 'vetDates'])->name('portal.vet-availability.vet-dates');

    Route::get('invoices', [InvoiceController::class, 'index'])->name('portal.invoices.index');
    Route::get('invoices/{id}', [InvoiceController::class, 'show'])->name('portal.invoices.show');
    Route::get('invoices/{id}/download', [InvoiceController::class, 'download'])->name('portal.invoices.download');
    Route::post('invoices/{id}/checkout', [InvoiceController::class, 'checkout'])->name('portal.invoices.checkout');

    Route::get('medical-records', [MedicalRecordController::class, 'index'])->name('portal.medical-records.index');
    Route::get('medical-records/{id}', [MedicalRecordController::class, 'show'])->name('portal.medical-records.show');

    Route::get('exams', [ExamController::class, 'index'])->name('portal.exams.index');
    Route::get('exams/anexos/{attachmentId}/visualizar', [ExamController::class, 'viewAttachment'])->name('portal.exams.attachments.view');
    Route::get('exams/anexos/{attachmentId}/baixar', [ExamController::class, 'downloadAttachment'])->name('portal.exams.attachments.download');

    Route::get('prescriptions', [PrescriptionController::class, 'index'])->name('portal.prescriptions.index');
    Route::get('prescriptions/{id}/pdf', [PrescriptionController::class, 'download'])->name('portal.prescriptions.download');

    Route::get('vaccinations', [\App\Http\Controllers\Portal\VaccinationController::class, 'index'])->name('portal.vaccinations.index');

    Route::get('documentos', [DocumentController::class, 'index'])->name('portal.documents.index');
    Route::get('documentos/certificados/{id}/pdf', [DocumentController::class, 'downloadCertificate'])->name('portal.documents.certificate.download');

    Route::get('loja', [StoreController::class, 'index'])->name('portal.store.index');
    Route::get('loja/horarios', [StoreController::class, 'slotsJson'])->name('portal.store.slots');
    Route::get('carrinho', [StoreController::class, 'cart'])->name('portal.cart.index');
    Route::post('carrinho/itens', [StoreController::class, 'addToCart'])->name('portal.cart.add');
    Route::patch('carrinho/itens/{id}', [StoreController::class, 'updateCartItem'])->name('portal.cart.update');
    Route::delete('carrinho/itens/{id}', [StoreController::class, 'removeCartItem'])->name('portal.cart.remove');
    Route::post('checkout', [StoreController::class, 'checkout'])->name('portal.checkout.store');

    Route::get('pedidos', [OrderController::class, 'index'])->name('portal.orders.index');
    Route::get('pedidos/{id}', [OrderController::class, 'show'])->name('portal.orders.show');
    Route::get('pedidos/{id}/status', [OrderController::class, 'statusJson'])->name('portal.orders.status');
    Route::post('pedidos/{id}/cancelar', [OrderController::class, 'cancel'])->name('portal.orders.cancel');

    Route::get('notificacoes', [NotificationController::class, 'index'])->name('portal.notifications.index');
    Route::post('notificacoes/ler-todas', [NotificationController::class, 'markAllRead'])->name('portal.notifications.read-all');
    Route::post('notificacoes/{id}/lida', [NotificationController::class, 'markRead'])->name('portal.notifications.read');

    Route::get('preferencias', [NotificationController::class, 'preferences'])->name('portal.preferences.edit');
    Route::put('preferencias', [NotificationController::class, 'updatePreferences'])->name('portal.preferences.update');

    Route::get('conta', [AccountController::class, 'show'])->name('portal.account.show');
    Route::put('conta', [AccountController::class, 'updateProfile'])->name('portal.account.update');
    Route::delete('conta/sessoes/{id}', [AccountController::class, 'revokeSession'])->name('portal.account.sessions.revoke');
    Route::post('conta/sessoes/revogar-outras', [AccountController::class, 'revokeOtherSessions'])->name('portal.account.sessions.revoke-others');
    Route::post('conta/whatsapp/codigo', [AccountController::class, 'requestPhoneChange'])->middleware('throttle:15,1')->name('portal.account.phone.request');
    Route::post('conta/whatsapp/confirmar', [AccountController::class, 'confirmPhoneChange'])->middleware('throttle:15,1')->name('portal.account.phone.confirm');

    Route::get('docs', [DocController::class, 'index'])->name('portal.docs.index');
    Route::get('docs/{page}', [DocController::class, 'show'])->name('portal.docs.show');
});
});
