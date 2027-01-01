<?php
/**
 * SPDX-FileCopyrightText: 2025 Wacken2012 and the nextcloud-verein contributors <https://github.com/Wacken2012/nextcloud-verein>
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-only
 */
return [
    'routes' => [
        // Dashboard page
        ['name' => 'page#index', 'url' => '/', 'verb' => 'GET'],

        // Dashboard data endpoints
        // Clubs (Vereine) and their bank accounts
        ['name' => 'club#index', 'url' => '/clubs', 'verb' => 'GET'],
        // Backups of the club tables (Nextcloud administrators only)
        ['name' => 'backup#index', 'url' => '/backups', 'verb' => 'GET'],
        ['name' => 'backup#create', 'url' => '/backups', 'verb' => 'POST'],
        ['name' => 'backup#previewRestore', 'url' => '/backups/{name}/preview', 'verb' => 'POST', 'requirements' => ['name' => 'verein-backup-[0-9]{8}-[0-9]{6}\.json\.gz']],
        ['name' => 'backup#restore', 'url' => '/backups/{name}/restore', 'verb' => 'POST', 'requirements' => ['name' => 'verein-backup-[0-9]{8}-[0-9]{6}\.json\.gz']],
        ['name' => 'backup#previewUpload', 'url' => '/backup-upload/preview', 'verb' => 'POST'],
        ['name' => 'backup#restoreUpload', 'url' => '/backup-upload/restore', 'verb' => 'POST'],
        ['name' => 'backup#download', 'url' => '/backups/{name}', 'verb' => 'GET', 'requirements' => ['name' => 'verein-backup-[0-9]{8}-[0-9]{6}\.json\.gz']],
        ['name' => 'club#create', 'url' => '/clubs', 'verb' => 'POST'],
        ['name' => 'club#update', 'url' => '/clubs/{clubId}', 'verb' => 'PUT'],
        ['name' => 'club#destroy', 'url' => '/clubs/{clubId}', 'verb' => 'DELETE'],
        ['name' => 'club#updateRoleMapping', 'url' => '/clubs/{clubId}/role-mapping', 'verb' => 'PUT'],
        ['name' => 'club#updateAccountGroup', 'url' => '/clubs/{clubId}/account-group', 'verb' => 'PUT'],
        ['name' => 'club#createFeeRate', 'url' => '/clubs/{clubId}/fee-rates', 'verb' => 'POST'],
        ['name' => 'club#updateFeeRate', 'url' => '/clubs/{clubId}/fee-rates/{rateId}', 'verb' => 'PUT'],
        ['name' => 'club#destroyFeeRate', 'url' => '/clubs/{clubId}/fee-rates/{rateId}', 'verb' => 'DELETE'],
        ['name' => 'club#createAccount', 'url' => '/clubs/{clubId}/accounts', 'verb' => 'POST'],
        ['name' => 'club#updateAccount', 'url' => '/clubs/{clubId}/accounts/{accountId}', 'verb' => 'PUT'],
        ['name' => 'club#destroyAccount', 'url' => '/clubs/{clubId}/accounts/{accountId}', 'verb' => 'DELETE'],
        ['name' => 'mollie#show', 'url' => '/clubs/{clubId}/mollie', 'verb' => 'GET'],
        ['name' => 'mollie#update', 'url' => '/clubs/{clubId}/mollie', 'verb' => 'PUT'],
        ['name' => 'mollie#destroy', 'url' => '/clubs/{clubId}/mollie', 'verb' => 'DELETE'],
        ['name' => 'mollie#discardLinks', 'url' => '/clubs/{clubId}/mollie/discard-links', 'verb' => 'POST'],
        ['name' => 'donation#index', 'url' => '/donations', 'verb' => 'GET'],
        ['name' => 'paymentLink#index', 'url' => '/payment-links', 'verb' => 'GET'],
        ['name' => 'paymentLink#send', 'url' => '/payment-links', 'verb' => 'POST'],
        ['name' => 'paymentLink#check', 'url' => '/payment-links/check', 'verb' => 'POST'],
        ['name' => 'paymentLink#withdraw', 'url' => '/payment-links/{id}', 'verb' => 'DELETE'],
        ['name' => 'paymentLink#resolve', 'url' => '/payment-links/{id}/resolve', 'verb' => 'POST'],

        // Self-service: the person linked to the logged-in Nextcloud account
        ['name' => 'me#index', 'url' => '/me', 'verb' => 'GET'],
        ['name' => 'me#export', 'url' => '/me/export', 'verb' => 'GET'],
        ['name' => 'mePayment#index', 'url' => '/me/payments', 'verb' => 'GET'],
        ['name' => 'mePayment#pay', 'url' => '/me/payments/fees/{feeId}', 'verb' => 'POST'],
        ['name' => 'mePayment#renew', 'url' => '/me/payments/renew', 'verb' => 'POST'],
        ['name' => 'mePayment#donate', 'url' => '/me/payments/donate', 'verb' => 'POST'],
        ['name' => 'mePayment#check', 'url' => '/me/payments/check', 'verb' => 'POST'],

        // Members - all of these need a clubId parameter
        ['name' => 'member#index', 'url' => '/members', 'verb' => 'GET'],
        // literal route must come before /members/{id}
        ['name' => 'member#lookup', 'url' => '/members/lookup', 'verb' => 'GET'],
        ['name' => 'memberImport#preview', 'url' => '/members/import/preview', 'verb' => 'POST'],
        ['name' => 'memberImport#run', 'url' => '/members/import', 'verb' => 'POST'],
        ['name' => 'member#searchUsers', 'url' => '/members/users', 'verb' => 'GET'],
        ['name' => 'member#attach', 'url' => '/memberships', 'verb' => 'POST'],
        ['name' => 'member#bulk', 'url' => '/members/bulk', 'verb' => 'POST'],
        ['name' => 'member#create', 'url' => '/members', 'verb' => 'POST'],
        ['name' => 'member#show', 'url' => '/members/{id}', 'verb' => 'GET'],
        ['name' => 'member#update', 'url' => '/members/{id}', 'verb' => 'PUT'],
        ['name' => 'member#destroy', 'url' => '/members/{id}', 'verb' => 'DELETE'],
        ['name' => 'member#sendWelcome', 'url' => '/members/{id}/welcome-mail', 'verb' => 'POST'],
        ['name' => 'member#welcomePdf', 'url' => '/members/{id}/welcome-pdf', 'verb' => 'GET'],
        ['name' => 'memberPhoto#show', 'url' => '/members/{id}/photo', 'verb' => 'GET'],
        ['name' => 'memberPhoto#upload', 'url' => '/members/{id}/photo', 'verb' => 'POST'],
        ['name' => 'memberPhoto#destroy', 'url' => '/members/{id}/photo', 'verb' => 'DELETE'],
        ['name' => 'memberPhoto#addressBook', 'url' => '/members/{id}/photo/address-book', 'verb' => 'PUT'],
        ['name' => 'member#setLeaveDate', 'url' => '/members/{id}/leave-date', 'verb' => 'PUT'],
        ['name' => 'member#deactivate', 'url' => '/members/{id}/deactivate', 'verb' => 'POST'],
        ['name' => 'member#activate', 'url' => '/members/{id}/activate', 'verb' => 'POST'],
        ['name' => 'member#anonymize', 'url' => '/members/{id}/anonymize', 'verb' => 'POST'],
        ['name' => 'member#export', 'url' => '/members/{id}/export', 'verb' => 'GET'],
        
        ['name' => 'finance#index', 'url' => '/finance', 'verb' => 'GET'],
        ['name' => 'finance#markPaid', 'url' => '/finance/mark-paid', 'verb' => 'POST'],
        ['name' => 'finance#flagOverdue', 'url' => '/finance/flag-overdue', 'verb' => 'POST'],
        ['name' => 'customField#index', 'url' => '/custom-fields', 'verb' => 'GET'],
        ['name' => 'customField#create', 'url' => '/custom-fields', 'verb' => 'POST'],
        ['name' => 'customField#update', 'url' => '/custom-fields/{id}', 'verb' => 'PUT'],
        ['name' => 'customField#destroy', 'url' => '/custom-fields/{id}', 'verb' => 'DELETE'],
        ['name' => 'customField#sections', 'url' => '/custom-sections', 'verb' => 'GET'],
        ['name' => 'customField#createSection', 'url' => '/custom-sections', 'verb' => 'POST'],
        ['name' => 'customField#updateSection', 'url' => '/custom-sections/{id}', 'verb' => 'PUT'],
        ['name' => 'customField#destroySection', 'url' => '/custom-sections/{id}', 'verb' => 'DELETE'],
        ['name' => 'clubGroup#index', 'url' => '/groups', 'verb' => 'GET'],
        ['name' => 'clubGroup#create', 'url' => '/groups', 'verb' => 'POST'],
        ['name' => 'clubGroup#update', 'url' => '/groups/{id}', 'verb' => 'PUT'],
        ['name' => 'clubGroup#destroy', 'url' => '/groups/{id}', 'verb' => 'DELETE'],
        ['name' => 'clubGroup#nextcloudGroups', 'url' => '/groups/nextcloud', 'verb' => 'GET'],
        ['name' => 'clubGroup#connect', 'url' => '/groups/{id}/nextcloud', 'verb' => 'PUT'],
        ['name' => 'clubGroup#members', 'url' => '/groups/{id}/members', 'verb' => 'GET'],
        ['name' => 'clubGroup#addMember', 'url' => '/groups/{id}/members', 'verb' => 'POST'],
        ['name' => 'clubGroup#updateMember', 'url' => '/group-members/{periodId}', 'verb' => 'PUT'],
        ['name' => 'clubGroup#removeMember', 'url' => '/group-members/{periodId}', 'verb' => 'DELETE'],
        ['name' => 'associationReport#show', 'url' => '/association-report', 'verb' => 'GET'],
        ['name' => 'associationReport#xml', 'url' => '/association-report/xml', 'verb' => 'POST'],
        ['name' => 'feeRun#preview', 'url' => '/fee-run/preview', 'verb' => 'POST'],
        ['name' => 'feeRun#run', 'url' => '/fee-run', 'verb' => 'POST'],
        ['name' => 'dunning#preview', 'url' => '/dunning/preview', 'verb' => 'POST'],
        ['name' => 'dunning#run', 'url' => '/dunning', 'verb' => 'POST'],
        ['name' => 'dunning#letters', 'url' => '/dunning/letters', 'verb' => 'GET'],
        ['name' => 'dunning#send', 'url' => '/dunning/send', 'verb' => 'POST'],
        ['name' => 'finance#create', 'url' => '/finance', 'verb' => 'POST'],
        ['name' => 'finance#update', 'url' => '/finance/{id}', 'verb' => 'PUT'],
        ['name' => 'finance#destroy', 'url' => '/finance/{id}', 'verb' => 'DELETE'],
        
        ['name' => 'sepa#export', 'url' => '/sepa/export', 'verb' => 'POST'],
        ['name' => 'sepa#preview', 'url' => '/sepa/preview', 'verb' => 'POST'],
        ['name' => 'sepa#bookingSummary', 'url' => '/sepa/booking-summary', 'verb' => 'POST'],
        ['name' => 'sepa#notice', 'url' => '/sepa/notice', 'verb' => 'POST'],
        ['name' => 'sepa#collections', 'url' => '/sepa/collections', 'verb' => 'GET'],
        ['name' => 'sepa#closeCollection', 'url' => '/sepa/collections/{id}/close', 'verb' => 'POST'],

        // Export endpoints
        ['name' => 'export#exportMembersAsCsv', 'url' => '/export/members/csv', 'verb' => 'GET'],
        ['name' => 'export#exportMembersAsPdf', 'url' => '/export/members/pdf', 'verb' => 'GET'],
        ['name' => 'export#exportFeesAsCsv', 'url' => '/export/fees/csv', 'verb' => 'GET'],
        ['name' => 'export#exportFeesAsPdf', 'url' => '/export/fees/pdf', 'verb' => 'GET'],

        // Statistics endpoints
        ['name' => 'statistics#getMemberStatistics', 'url' => '/statistics/members', 'verb' => 'GET'],
        ['name' => 'statistics#getFeeStatistics', 'url' => '/statistics/fees', 'verb' => 'GET'],

        ['name' => 'auditLog#index', 'url' => '/audit-log', 'verb' => 'GET'],

        // RBAC & permissions
        ['name' => 'role#index', 'url' => '/roles', 'verb' => 'GET'],
        ['name' => 'role#store', 'url' => '/roles', 'verb' => 'POST'],
        // literal single-segment routes must come before /roles/{id}, which
        // would otherwise greedily match them (e.g. id='search-users')
        ['name' => 'role#searchUsers', 'url' => '/roles/search-users', 'verb' => 'GET'],
        ['name' => 'role#clubAssignments', 'url' => '/roles/assignments', 'verb' => 'GET'],
        ['name' => 'role#assignRole', 'url' => '/roles/users', 'verb' => 'POST'],
        ['name' => 'role#removeRoles', 'url' => '/roles/users', 'verb' => 'DELETE'],
        ['name' => 'role#getUserRoles', 'url' => '/roles/users/{userId}', 'verb' => 'GET'],
        ['name' => 'role#show', 'url' => '/roles/{id}', 'verb' => 'GET'],
        ['name' => 'role#update', 'url' => '/roles/{id}', 'verb' => 'PUT'],
        ['name' => 'role#destroy', 'url' => '/roles/{id}', 'verb' => 'DELETE'],

        ['name' => 'permission#index', 'url' => '/permissions', 'verb' => 'GET'],

    ]
];
