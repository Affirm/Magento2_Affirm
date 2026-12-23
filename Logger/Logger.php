<?php
namespace Astound\Affirm\Logger;

use Astound\Affirm\Api\LoggerInterface;

/**
 * The Affirm logger: what Astound\Affirm\Api\LoggerInterface is bound to. Its destinations are the handlers listed in
 * di.xml.
 */
class Logger extends \Monolog\Logger implements LoggerInterface
{
}
