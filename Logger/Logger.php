<?php
namespace Astound\Affirm\Logger;

use Astound\Affirm\Api\AffirmLoggerInterface;

/**
 * The Affirm logger: what Astound\Affirm\Api\AffirmLoggerInterface is bound to. Its destinations are the handlers listed in
 * di.xml.
 */
class Logger extends \Monolog\Logger implements AffirmLoggerInterface
{
}
