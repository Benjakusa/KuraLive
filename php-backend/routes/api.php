<?php

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\ContactsController;
use App\Http\Controllers\Api\CoreController;
use App\Http\Controllers\Api\DarajaController;
use App\Http\Controllers\Api\PollController;
use App\Http\Controllers\Api\SmsController;
use App\Http\Controllers\Api\SocialController;
use App\Http\Controllers\Api\UploadController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function (): void {
    Route::post('/signup', [AuthController::class, 'signup'])->middleware('auth.throttle:signup');
    Route::post('/login', [AuthController::class, 'login'])->middleware('auth.throttle:login');
    Route::post('/admin-mfa/verify', [AuthController::class, 'verifyAdminMfa'])->middleware('auth.throttle:login');
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('auth.throttle:forgot-password');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('auth.throttle:reset-password');

    Route::middleware(['auth.session', 'auth.throttle:default'])->group(function (): void {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/logout-all', [AuthController::class, 'logoutAll']);
        Route::post('/change-password', [AuthController::class, 'changePassword']);
    });
});

Route::middleware(['auth.session', 'auth.throttle:default', 'role:manager'])->group(function (): void {
    Route::get('/polls', [PollController::class, 'index']);
    Route::post('/polls', [PollController::class, 'store']);
    Route::get('/polls/{pollId}', [PollController::class, 'show']);
    Route::put('/polls/{pollId}', [PollController::class, 'update']);
    Route::delete('/polls/{pollId}', [PollController::class, 'destroy']);
    Route::get('/polls/{pollId}/results', [PollController::class, 'results']);
});

Route::middleware(['auth.session', 'auth.throttle:default'])->group(function (): void {
    Route::get('/profile', [CoreController::class, 'profile']);
    Route::get('/elections', [CoreController::class, 'elections']);
    Route::post('/elections', [CoreController::class, 'saveElection']);
    Route::get('/stations', [CoreController::class, 'stations']);
    Route::post('/stations', [CoreController::class, 'createStation']);
    Route::delete('/stations/{stationId}', [CoreController::class, 'deleteStation']);
    Route::get('/agents', [CoreController::class, 'agents']);
    Route::get('/results', [CoreController::class, 'results']);
    Route::post('/results', [CoreController::class, 'submitResult']);
    Route::get('/subscriptions', [CoreController::class, 'subscription']);
    Route::post('/subscriptions/upgrade', [CoreController::class, 'upgradeSubscription']);
    Route::post('/subscriptions/activate', [CoreController::class, 'activateSubscription']);
    Route::get('/payment-history', [CoreController::class, 'paymentHistory']);
    Route::post('/upload', [UploadController::class, 'store']);
});

Route::middleware(['auth.session', 'auth.throttle:default', 'role:manager'])->group(function (): void {
    Route::post('/agents', [CoreController::class, 'createAgent']);
    Route::put('/agents/{agentId}', [CoreController::class, 'updateAgent']);
    Route::delete('/agents/{agentId}', [CoreController::class, 'deleteAgent']);
});

Route::middleware(['auth.session', 'auth.throttle:default', 'role:manager'])->get('/managers', [CoreController::class, 'managers']);

Route::prefix('contacts')->middleware(['auth.session', 'auth.throttle:default', 'role:manager'])->group(function (): void {
    Route::get('/', [ContactsController::class, 'index']);
    Route::post('/import', [ContactsController::class, 'import']);
    Route::get('/groups', [ContactsController::class, 'groups']);
    Route::get('/group-phones', [ContactsController::class, 'groupPhones']);
    Route::delete('/group', [ContactsController::class, 'deleteGroup']);
    Route::delete('/{contactId}', [ContactsController::class, 'delete']);
});

Route::prefix('admin')->middleware(['auth.session', 'auth.throttle:default', 'role:admin'])->group(function (): void {
    Route::get('/stats', [AdminController::class, 'stats']);
    Route::get('/clients', [AdminController::class, 'clients']);
    Route::put('/clients/{clientId}', [AdminController::class, 'updateClient']);
    Route::delete('/clients/{clientId}', [AdminController::class, 'deleteClient']);
    Route::put('/clients/{clientId}/status', [AdminController::class, 'updateClientStatus']);
    Route::get('/all-profiles', [AdminController::class, 'allProfiles']);
    Route::get('/billing', [AdminController::class, 'billing']);
    Route::post('/billing/{paymentId}/mark-paid', [AdminController::class, 'markPaid']);
    Route::get('/analytics', [AdminController::class, 'analytics']);
    Route::get('/table/{tableName}', [AdminController::class, 'table']);
    Route::get('/table-counts', [AdminController::class, 'tableCounts']);
});

Route::get('/public/poll/{shareToken}', [PollController::class, 'publicShow'])->middleware('auth.throttle:public-poll');
Route::post('/public/poll/{shareToken}/vote', [PollController::class, 'publicVote'])->middleware('auth.throttle:public-vote');
Route::post('/sms/delivery-report', [SmsController::class, 'deliveryReport'])->middleware('auth.throttle:default');
Route::prefix('sms')->middleware(['auth.session', 'auth.throttle:default', 'role:manager'])->group(function (): void {
    Route::get('/campaigns', [SmsController::class, 'campaigns']);
    Route::delete('/campaigns/{campaignId}', [SmsController::class, 'deleteCampaign']);
    Route::post('/broadcast', [SmsController::class, 'broadcast']);
    Route::post('/upload-numbers', [SmsController::class, 'uploadNumbers']);
    Route::get('/templates', [SmsController::class, 'templates']);
    Route::post('/templates', [SmsController::class, 'createTemplate']);
    Route::delete('/templates/{templateId}', [SmsController::class, 'deleteTemplate']);
});

Route::prefix('daraja')->group(function (): void {
    Route::post('/callback', [DarajaController::class, 'callback'])->middleware('auth.throttle:default');
    Route::middleware(['auth.session', 'auth.throttle:default'])->group(function (): void {
        Route::post('/stk-push', [DarajaController::class, 'stkPush']);
        Route::post('/stk-status', [DarajaController::class, 'stkStatus']);
        Route::post('/send-email', [DarajaController::class, 'sendAgentEmail']);
    });
});

Route::prefix('social')->middleware(['auth.session', 'auth.throttle:default', 'role:manager'])->group(function (): void {
    Route::get('/accounts', [SocialController::class, 'accounts']);
    Route::post('/accounts/connect', [SocialController::class, 'connect']);
    Route::post('/accounts/{accountId}/disconnect', [SocialController::class, 'disconnect']);
    Route::get('/posts', [SocialController::class, 'posts']);
    Route::post('/posts', [SocialController::class, 'createPost']);
    Route::put('/posts/{postId}', [SocialController::class, 'updatePost']);
    Route::delete('/posts/{postId}', [SocialController::class, 'deletePost']);
    Route::get('/metrics', [SocialController::class, 'metrics']);
    Route::post('/metrics', [SocialController::class, 'saveMetric']);
    Route::get('/mentions', [SocialController::class, 'mentions']);
    Route::get('/keywords', [SocialController::class, 'keywords']);
    Route::post('/keywords', [SocialController::class, 'createKeyword']);
    Route::delete('/keywords/{keywordId}', [SocialController::class, 'deleteKeyword']);
    Route::get('/competitors', [SocialController::class, 'competitors']);
    Route::post('/competitors', [SocialController::class, 'createCompetitor']);
    Route::delete('/competitors/{competitorId}', [SocialController::class, 'deleteCompetitor']);
});
