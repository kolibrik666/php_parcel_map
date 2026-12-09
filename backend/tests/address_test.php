<?php
declare(strict_types=1);

// Run: php -d zend.assertions=1 backend/tests/address_test.php
require __DIR__ . '/../src/address.php';

assert(parseAddressQuery('Václavské nám. 68') === ['street' => 'Václavské nám.', 'first' => 68, 'second' => null, 'town' => '']);
assert(parseAddressQuery('Václavské náměstí 1700/68, Praha') === ['street' => 'Václavské náměstí', 'first' => 1700, 'second' => 68, 'town' => 'Praha']);
assert(parseAddressQuery('Korunní 10a') === ['street' => 'Korunní', 'first' => 10, 'second' => null, 'town' => '']);
assert(parseAddressQuery('Korunní') === ['street' => 'Korunní', 'first' => null, 'second' => null, 'town' => '']);
assert(parseAddressQuery('28. října 5')['street'] === '28. října');

assert(streetLikePattern('Václavské nám.') === 'Václavské nám%');
assert(streetLikePattern('nám. Míru') === 'nám% Míru%');
assert(streetLikePattern('Korunní') === 'Korunní%');
assert(streetLikePattern('nábř.  Kpt. Jaroše') === 'nábř% Kpt% Jaroše%');

echo "OK\n";
