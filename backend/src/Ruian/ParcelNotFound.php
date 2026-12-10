<?php
declare(strict_types=1);

namespace App\Ruian;

/** No parcel matches the request: the API replies 404. */
final class ParcelNotFound extends \OutOfBoundsException
{
    public function __construct()
    {
        parent::__construct('Parcela nenalezena');
    }
}
