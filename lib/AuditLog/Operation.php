<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ApproveLinks\AuditLog;

/**
 * Admin audit log operations of this app.
 */
enum Operation: string {
	case LinkCreated = 'approve_links.link.created';
	case LinkApproved = 'approve_links.link.approved';
	case LinkRejected = 'approve_links.link.rejected';
}
