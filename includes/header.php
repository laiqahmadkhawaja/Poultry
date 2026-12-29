<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/functions.php';

requireLogin();
$pdo = getPDO();
$settings = getSettings($pdo);
$user = currentUser();
$currentPage = basename($_SERVER['PHP_SELF']);
$pageTitle = $pageTitle ?? 'Dashboard';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="theme-color" content="#0F3D2E">
    <title><?= h($pageTitle) ?> — <?= h($settings['business_name']) ?></title>
    <link rel="manifest" href="manifest.json">
    <link rel="icon" type="image/svg+xml" href="assets/icons/icon.svg">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="sidebar-backdrop" id="sidebarBackdrop" onclick="toggleSidebar(false)"></div>

<div class="app-shell">
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-brand">
            <div class="brand-logo">🐔</div>
            <div class="brand-text">
                <h2><?= h($settings['business_name']) ?></h2>
                <span><?= h($settings['tagline']) ?></span>
            </div>
        </div>
        <nav class="sidebar-nav">
            <a href="index.php" class="nav-link <?= $currentPage === 'index.php' ? 'active' : '' ?>">
                <span class="nav-icon">📊</span> Dashboard / ڈیش بورڈ
            </a>
            <a href="pos.php" class="nav-link <?= $currentPage === 'pos.php' ? 'active' : '' ?>">
                <span class="nav-icon">⚖️</span> Shop Billing / دکان بلنگ
            </a>
            <a href="shops.php" class="nav-link <?= $currentPage === 'shops.php' ? 'active' : '' ?>">
                <span class="nav-icon">🏪</span> Shops &amp; Khata / کھاتہ
            </a>
            <a href="ledgers.php" class="nav-link <?= $currentPage === 'ledgers.php' ? 'active' : '' ?>">
                <span class="nav-icon">📒</span> Party Ledgers / لیجر
            </a>
            <a href="vehicles.php" class="nav-link <?= $currentPage === 'vehicles.php' ? 'active' : '' ?>">
                <span class="nav-icon">🚚</span> Gaadi Supply / گاڑی سپلائی
            </a>
            <a href="kachra.php" class="nav-link <?= $currentPage === 'kachra.php' ? 'active' : '' ?>">
                <span class="nav-icon">♻️</span> Kachra Supply / کچرا سپلائی
            </a>
            <a href="farms.php" class="nav-link <?= $currentPage === 'farms.php' ? 'active' : '' ?>">
                <span class="nav-icon">🚜</span> Farm Purchase / فارم خریداری
            </a>
            <a href="expenses.php" class="nav-link <?= $currentPage === 'expenses.php' ? 'active' : '' ?>">
                <span class="nav-icon">💸</span> Expenses &amp; Cashbook
            </a>
            <a href="accounts.php" class="nav-link <?= $currentPage === 'accounts.php' ? 'active' : '' ?>">
                <span class="nav-icon">🏦</span> Accounts &amp; Wallets
            </a>
            <a href="reports.php" class="nav-link <?= $currentPage === 'reports.php' ? 'active' : '' ?>">
                <span class="nav-icon">📈</span> Daily Reports
            </a>
            <?php if (isAdmin()): ?>
            <a href="settings.php" class="nav-link <?= $currentPage === 'settings.php' ? 'active' : '' ?>">
                <span class="nav-icon">⚙️</span> Settings &amp; Rates
            </a>
            <?php endif; ?>
        </nav>
        <div class="sidebar-footer">
            <div class="user-chip">
                <div>
                    <strong><?= h($user['name']) ?></strong><br>
                    <small style="color:#A7C4B5; text-transform:capitalize;"><?= h($user['role']) ?></small>
                </div>
                <a href="logout.php" class="logout-btn">Logout</a>
            </div>
        </div>
    </aside>

    <div class="main-area">
        <header class="topbar">
            <div class="topbar-left">
                <button type="button" class="menu-toggle" onclick="toggleSidebar(true)" aria-label="Menu">☰</button>
                <h1 class="page-title"><?= h($pageTitle) ?></h1>
            </div>
            <div class="topbar-actions" style="display:flex; gap:8px; align-items:center; flex-shrink:0;">
                <span class="badge badge-success" style="font-size:12px; white-space:nowrap;">Live: <?= formatMoney((float)$settings['live_rate'], $settings['currency']) ?>/kg</span>
                <a href="pos.php" class="btn btn-primary btn-sm" style="white-space:nowrap;">+ Shop Bill</a>
            </div>
        </header>

        <main class="content-wrap">
            <?php if ($fl = flash('main')): ?>
                <div class="alert alert-<?= h($fl['type']) ?>"><?= h($fl['msg']) ?></div>
            <?php endif; ?>
