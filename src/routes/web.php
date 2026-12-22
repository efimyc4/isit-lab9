<?php
use App\Controllers\Api\AttendanceController;
use App\Controllers\Api\AuthController;
use App\Controllers\HomeController;

$router->get('/', [HomeController::class, 'index']);
$router->post('/api/auth/login', [AuthController::class, 'login']);
$router->get('/api/auth/me', [AuthController::class, 'me']);
$router->post('/api/auth/logout', [AuthController::class, 'logout']);

$router->get('/api/lessons', [AttendanceController::class, 'lessons']);
$router->get('/api/lessons/{id}', [AttendanceController::class, 'lesson']);
$router->get('/api/lessons/{id}/attendance', [AttendanceController::class, 'roster']);
$router->post('/api/lessons/{id}/attendance', [AttendanceController::class, 'store']);
$router->get('/api/lessons/{id}/attendance/{student}', [AttendanceController::class, 'show']);
$router->put('/api/lessons/{id}/attendance/{student}', [AttendanceController::class, 'update']);
$router->patch('/api/lessons/{id}/attendance/{student}', [AttendanceController::class, 'update']);
$router->delete('/api/lessons/{id}/attendance/{student}', [AttendanceController::class, 'destroy']);
$router->get('/api/attendance', [AttendanceController::class, 'index']);
$router->get('/api/me/attendance', [AttendanceController::class, 'mine']);
$router->get('/api/reports/attendance', [AttendanceController::class, 'report']);
