<?php
declare(strict_types=1);

namespace Astound\Affirm\Api;

/**
 * The one logging interface of the Affirm module (PSR-3). Every class logs through it; where a record goes is not the
 * caller's business: the destinations (log file, admin database, Affirm's error tracker, and others added in di.xml)
 * are chosen and given a minimum level in the admin, under Stores > Configuration > Sales > Payment Methods > Affirm > Logging.
 *
 * Context keys with a special meaning:
 * - `exception`: a Throwable, as in PSR-3.
 * - `affirm_report`: ['transaction_step' => string, 'error_type' => string, 'error_message' => string|null,
 *   'is_telesales' => bool], marks the record as one to send to Affirm's error tracker as well.
 */
interface AffirmLoggerInterface extends \Psr\Log\LoggerInterface
{
}
