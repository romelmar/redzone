<?php

use App\Http\Controllers\Api\AddonController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PlanController;
use App\Http\Controllers\Api\ServiceCreditController;
use App\Http\Controllers\Api\SOAController;
use App\Http\Controllers\Api\SubscriberController;
use App\Http\Controllers\Api\SubscriptionHistoryController;
use App\Http\Controllers\Api\SubscriptionStatusController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\RegisteredUserController;

use App\Http\Controllers\Api\SubscriptionController;
use App\Http\Controllers\Api\BillingController;
use App\Http\Controllers\Api\CollectionController;
use App\Http\Controllers\Api\CollectionAssignmentController;
use App\Http\Controllers\Api\CollectionRouteController;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum'])->get('/user', function (Request $request) {
    return $request->user();
});


// Route::post('/login', [AuthenticatedSessionController::class, 'store']);
// Route::post('/register', [RegisteredUserController::class, 'store']);

Route::post('/auth/login', [AuthenticatedSessionController::class, 'store']);
Route::post('/auth/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth:sanctum');

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/subscriptions/{subscription}/sms-reminder/preview', [\App\Http\Controllers\Api\SmsReminderController::class, 'preview'])->middleware('throttle:30,1');
    Route::put('/subscriptions/{subscription}/sms-reminder/preference', [\App\Http\Controllers\Api\SmsReminderController::class, 'preference']);
    Route::post('/subscriptions/{subscription}/sms-reminder', [\App\Http\Controllers\Api\SmsReminderController::class, 'send'])->middleware('throttle:10,1');
    Route::get('/sms-reminders', [\App\Http\Controllers\Api\SmsReminderController::class, 'index']);
    Route::post('/sms-reminders/{smsReminder}/sync', [\App\Http\Controllers\Api\SmsReminderController::class, 'sync'])->middleware('throttle:10,1');
    Route::post('/subscriptions/{subscription}/payment-link', [\App\Http\Controllers\Api\OnlinePaymentController::class, 'create'])->middleware('throttle:20,1');
    Route::get('/online-payments', [\App\Http\Controllers\Api\OnlinePaymentController::class, 'index']);
    Route::get('/online-payments/{onlinePayment}/link', [\App\Http\Controllers\Api\OnlinePaymentController::class, 'link']);
    Route::post('/online-payments/{onlinePayment}/sync', [\App\Http\Controllers\Api\OnlinePaymentController::class, 'sync'])->middleware('throttle:10,1');
    Route::post('/online-payments/{onlinePayment}/expire', [\App\Http\Controllers\Api\OnlinePaymentController::class, 'expire'])->middleware('throttle:10,1');
    Route::post('/online-payments/{onlinePayment}/recover', [\App\Http\Controllers\Api\OnlinePaymentController::class, 'recover'])->middleware('throttle:10,1');
    Route::post('/online-payments/{onlinePayment}/settlement', [\App\Http\Controllers\Api\OnlinePaymentController::class, 'settlement'])->middleware('throttle:10,1');
    Route::get('/operations/dashboard', [\App\Http\Controllers\Api\OperationsController::class, 'dashboard']);
    Route::get('/operations/accounts/print', [\App\Http\Controllers\Api\OperationsController::class, 'printAccounts']);
    Route::get('/operations/accounts', [\App\Http\Controllers\Api\OperationsController::class, 'accounts']);
    Route::get('/operations/reconciliation', [\App\Http\Controllers\Api\OperationsController::class, 'reconciliation']);
    Route::post('/operations/remittances', [\App\Http\Controllers\Api\OperationsController::class, 'remit']);
    Route::post('/operations/remittances/{remittance}/void', [\App\Http\Controllers\Api\OperationsController::class, 'voidRemittance']);
    Route::get('/operations/payment-audits', [\App\Http\Controllers\Api\OperationsController::class, 'audits']);
    Route::get('/subscribers/search', [SubscriberController::class, 'search']);
    Route::get('/subscribers-with-dues', [BillingController::class, 'subscribersWithDues']);
    // Route::get('/subscriptions', [SubscriptionController::class, 'index']);
    // Route::get('/subscriptions/{id}', [SubscriptionController::class, 'show']);


    // Route::get('/plans', [PlanController::class, 'index'])->name('plans.index');
    Route::get('plans/options', [PlanController::class, 'options']);
    Route::apiResource('plans', PlanController::class);


    Route::apiResource('subscribers', SubscriberController::class);

    Route::get('subscriptions/options', [SubscriptionController::class, 'options']);

    Route::apiResource('subscriptions', SubscriptionController::class);

    Route::apiResource('addons', AddonController::class);
    Route::apiResource('payments', PaymentController::class);
    Route::apiResource('serviceCredits', ServiceCreditController::class);



    Route::get('/dues', [BillingController::class, 'subscribersWithDues']);
    Route::get('/billing-statements', [BillingController::class, 'subscribersWithDues'])->name('billing-statements.index');
    Route::get('/subscriptions/{subscription}/billing-statement', [BillingController::class, 'soaPdf']);
    Route::post('/subscriptions/{subscription}/billing-statement/email', [BillingController::class, 'sendSoa'])->middleware('throttle:10,1');
    Route::get('/subscriptions/{subscription}/account-statement', [\App\Http\Controllers\Api\AccountStatementController::class, 'preview']);
    Route::get('/subscriptions/{subscription}/account-statement/pdf', [\App\Http\Controllers\Api\AccountStatementController::class, 'download']);
    Route::post('/subscriptions/{subscription}/account-statement/email', [\App\Http\Controllers\Api\AccountStatementController::class, 'email'])->middleware('throttle:10,1');

    // Route::get('/subscriptions/{subscription}/soa-json', [BillingController::class, 'soaJson']);
    // Route::get('/subscriptions/{subscription}/soa', [BillingController::class, 'soaPdf']);
    // Route::post('/subscriptions/{subscription}/send-soa', [BillingController::class, 'sendSoa'])->middleware('throttle:10,1');
    // Route::get('/subscriptions/{subscription}/soa', [SOAController::class, 'download'])->name('subscriptions.soa.download');
    // Route::post('/subscriptions/{subscription}/soa/email', [SOAController::class, 'email'])->name('subscriptions.soa.email');

    Route::get('/subscriptions/{subscription}/soa-json', [BillingController::class, 'soaJson']);
    Route::get('/subscriptions/{subscription}/soa',      [BillingController::class, 'soaPdf']);
    Route::post('/subscriptions/{subscription}/send-soa', [BillingController::class, 'sendSoa'])->middleware('throttle:10,1');

    Route::get('/subscriptions/{subscription}/history', [SubscriptionHistoryController::class, 'index']);
    Route::get('/subscriptions/{subscription}/payment-history', [\App\Http\Controllers\Api\PaymentHistoryController::class, 'index']);
Route::get('/subscriptions/{subscription}/transfer-reward', [\App\Http\Controllers\Api\TransferRewardController::class, 'preview']);
Route::post('/subscriptions/{subscription}/transfer-reward', [\App\Http\Controllers\Api\TransferRewardController::class, 'store']);
    Route::post('/subscriptions/{subscription}/assign-collector', [SubscriptionController::class, 'assignCollector']);

    // Route::post('/subscriptions/{subscription}/activate', [SubscriptionStatusController::class, 'activate']);
    // Route::post('/subscriptions/{subscription}/deactivate', [SubscriptionStatusController::class, 'deactivate']);



    Route::prefix('subscriptions')->group(function () {
        Route::post('{subscription}/activate', [SubscriptionController::class, 'activate']);
        Route::post('{subscription}/deactivate', [SubscriptionController::class, 'deactivate']);
        Route::post('{subscription}/suspend', [SubscriptionController::class, 'deactivate']);

        // Route::get('{subscription}/history', [SubscriptionController::class, 'history']);
        Route::get('{subscription}/history', [SubscriptionHistoryController::class, 'index']);
    });

    Route::get('/collection-sheet', [CollectionController::class, 'collectionSheet']);


    Route::get('/collection-assignments', [CollectionAssignmentController::class, 'index']);
    Route::post('/collection-assignments', [CollectionAssignmentController::class, 'store']);
    Route::delete('/collection-assignments/{collectionAssignment}', [CollectionAssignmentController::class, 'destroy']);

    Route::post('/collection-assignments/bulk-reassign', [CollectionAssignmentController::class, 'bulkReassign']);
    Route::post('/collection-assignments/bulk-delete', [CollectionAssignmentController::class, 'bulkDelete']);



    Route::get('/collection-route', [CollectionRouteController::class, 'index']);
    Route::get('/collection-route/pdf', [CollectionRouteController::class, 'exportPdf']);
    Route::get('/collection-sheet/print', [CollectionController::class, 'printCollectionSheet']);



    Route::post('/collection-sheet/assign-collector', [CollectionAssignmentController::class, 'assignFromCollectionSheet']);
    Route::delete('/collection-sheet/{assignment}', [CollectionController::class, 'removeAssignment']);
});

// Bearer payment tokens authenticate public actions; signed callbacks authenticate webhooks.
Route::prefix('public/payments')->middleware('throttle:60,1')->group(function () {
    Route::get('{token}', [\App\Http\Controllers\Api\OnlinePaymentController::class, 'status']);
    Route::post('{token}/checkout', [\App\Http\Controllers\Api\OnlinePaymentController::class, 'checkout'])->middleware('throttle:10,1');
    Route::post('{token}/sync', [\App\Http\Controllers\Api\OnlinePaymentController::class, 'syncPublic'])->middleware('throttle:6,1');
});
Route::post('webhooks/paymongo', [\App\Http\Controllers\Api\OnlinePaymentController::class, 'webhook'])->middleware('throttle:120,1');
