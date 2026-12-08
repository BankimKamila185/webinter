<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BusinessController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\FactController;
use App\Http\Controllers\Api\ResearchController;
use App\Http\Controllers\Api\SectionController;
use App\Http\Controllers\Api\SourceController;
use App\Http\Controllers\Api\WebsiteController;
use Illuminate\Support\Facades\Route;

// Public health check
Route::get('/health', fn () => response()->json(['status' => 'ok']));

// Public published websites (unauthenticated, published only)
Route::get('/public/sites/{slug}', [WebsiteController::class, 'publicShow']);
Route::get('/public/sites/{slug}/media/{source}', [SourceController::class, 'servePublicMedia']);

// Authentication routes (rate-limited)
Route::middleware('throttle:auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
});

// Protected API routes
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'user']);
    Route::put('/user/profile', [AuthController::class, 'updateProfile']);
    Route::put('/user/password', [AuthController::class, 'updatePassword']);

    Route::get('/dashboard', [DashboardController::class, 'summary']);

    // Businesses
    Route::post('/businesses', [BusinessController::class, 'store']);
    Route::get('/businesses', [BusinessController::class, 'index']);
    Route::get('/businesses/{business}', [BusinessController::class, 'show']);
    Route::put('/businesses/{business}', [BusinessController::class, 'update']);
    Route::delete('/businesses/{business}', [BusinessController::class, 'destroy']);

    // Sources & Uploads
    Route::post('/businesses/{business}/sources', [SourceController::class, 'store']);
    Route::get('/businesses/{business}/sources', [SourceController::class, 'index']);
    Route::get('/sources/{source}/file', [SourceController::class, 'serveFile']);
    Route::delete('/sources/{source}', [SourceController::class, 'destroy']);

    // Research & Ambiguous Candidate Disambiguation
    Route::post('/businesses/{business}/research', [ResearchController::class, 'run'])
        ->middleware('throttle:ai');
    Route::post('/businesses/{business}/candidates/{candidate}/select', [ResearchController::class, 'selectCandidate']);

    // Extracted Facts & Conflict Resolution
    Route::get('/businesses/{business}/facts', [FactController::class, 'index']);
    Route::post('/businesses/{business}/facts', [FactController::class, 'store']);
    Route::put('/facts/{fact}/verify', [FactController::class, 'verify']);
    Route::put('/facts/{fact}/reject', [FactController::class, 'reject']);

    // Websites & Generation
    Route::post('/businesses/{business}/generate', [WebsiteController::class, 'generate'])
        ->middleware('throttle:ai');
    Route::get('/websites', [WebsiteController::class, 'index']);
    Route::get('/websites/{website}', [WebsiteController::class, 'show']);
    Route::put('/websites/{website}', [WebsiteController::class, 'update']);
    Route::delete('/websites/{website}', [WebsiteController::class, 'destroy']);

    // Sections
    Route::post('/websites/{website}/sections', [SectionController::class, 'store']);
    Route::put('/sections/{section}', [SectionController::class, 'update']);
    Route::post('/sections/{section}/regenerate', [SectionController::class, 'regenerate'])
        ->middleware('throttle:ai');
    Route::delete('/sections/{section}', [SectionController::class, 'destroy']);

    // Publishing
    Route::post('/websites/{website}/publish', [WebsiteController::class, 'publish']);
    Route::post('/websites/{website}/unpublish', [WebsiteController::class, 'unpublish']);
});
