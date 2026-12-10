<?php
declare(strict_types=1);

namespace App\Http;

/** ČÚZK did not answer, or answered with an error: the API replies 502. */
final class UpstreamUnavailable extends \RuntimeException
{
}
