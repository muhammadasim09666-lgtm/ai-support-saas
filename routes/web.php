<?php

use App\Http\Controllers\ConversationsController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentsController;
use App\Http\Controllers\OrganizationsController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\UsageController;
use App\Http\Controllers\WelcomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', WelcomeController::class);

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'verified', 'organization'])
    ->name('dashboard');

// Day 4 — dashboard shell placeholder routes (features land later).
Route::middleware(['auth', 'verified', 'organization'])->group(function () {
    // Day 41 — the knowledge base IS the documents: there are no
    // separate collections, so /knowledge-base redirects to the
    // Documents list instead of a second view of the same rows.
    // The name stays so bookmarks and old links still resolve.
    Route::redirect('/knowledge-base', '/documents', 301)->name('knowledge-base');

    // Day 9 — documents: list, upload, delete (show landed Day 8).
    // The index keeps the Day 4 route name 'documents' so the sidebar
    // and dashboard links keep working.
    Route::get('/documents', [DocumentsController::class, 'index'])->name('documents');
    Route::post('/documents', [DocumentsController::class, 'store'])->middleware('throttle:upload')->name('documents.store');
    // Day 34 — retry a failed document. Shares the upload limiter:
    // a retry dispatches a processing job, so it is rate-limited
    // like an upload rather than a free repeat button.
    Route::post('/documents/{document}/retry', [DocumentsController::class, 'retry'])->middleware('throttle:upload')->name('documents.retry');
    Route::delete('/documents/{document}', [DocumentsController::class, 'destroy'])->name('documents.destroy');
    // Day 18 — conversations: list, create, ask (show landed Day 8).
    // The list keeps the Day 4 route name 'conversations' so the
    // sidebar and dashboard links keep working.
    Route::get('/conversations', [ConversationsController::class, 'index'])->name('conversations');
    Route::post('/conversations', [ConversationsController::class, 'store'])->middleware('throttle:conversations')->name('conversations.store');
    // Day 23 — both ask endpoints share the 'ask' limiter.
    Route::post('/conversations/{conversation}/messages', [ConversationsController::class, 'storeMessage'])->middleware('throttle:ask')->name('conversations.messages.store');
    // Day 20 — streamed ask (SSE). Same auth/scoping/validation
    // as the non-streaming ask; the UI falls back to it.
    Route::post('/conversations/{conversation}/messages/stream', [ConversationsController::class, 'storeMessageStream'])->middleware('throttle:ask')->name('conversations.messages.stream');
    // Day 39 — safe retry: re-answer a saved question that has
    // no answer yet. Shares the 'ask' limiter with the ask
    // endpoints, so a retry loop cannot burn unlimited attempts.
    Route::post('/conversations/{conversation}/messages/{message}/retry', [ConversationsController::class, 'retryMessage'])->middleware('throttle:ask')->name('conversations.messages.retry');

    // Day 8 — minimal show endpoints, policy-authorized (no edit/delete/chat UI yet).
    Route::get('/documents/{document}', [DocumentsController::class, 'show'])->name('documents.show');
    Route::get('/conversations/{conversation}', [ConversationsController::class, 'show'])->name('conversations.show');
    // Day 22 — usage dashboard (replaces the Day 4 placeholder).
    Route::get('/usage', [UsageController::class, 'index'])->name('usage');
    // Day 27: Route::inertia() (not a closure) so `route:cache`
    // works — see docs/DEPLOYMENT.md. Same page, same props.
    Route::inertia('/settings', 'Settings/Index')->name('settings');

    // Day 7 — minimal organization surface.
    Route::get('/organizations', [OrganizationsController::class, 'index'])->name('organizations.index');
    Route::post('/organizations', [OrganizationsController::class, 'store'])->name('organizations.store');
    Route::get('/organizations/{organization}', [OrganizationsController::class, 'show'])->name('organizations.show');
    // Day 43 — rename (owner/admin) and member role changes.
    Route::put('/organizations/{organization}', [OrganizationsController::class, 'update'])->name('organizations.update');
    Route::patch('/organizations/{organization}/members/{user}', [OrganizationsController::class, 'updateMemberRole'])->name('organizations.members.update');
    Route::post('/organizations/{organization}/switch', [OrganizationsController::class, 'switch'])->name('organizations.switch');
});

Route::middleware(['auth', 'organization'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
