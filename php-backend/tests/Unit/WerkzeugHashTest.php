<?php

namespace Tests\Unit;

use App\Support\WerkzeugHash;
use PHPUnit\Framework\TestCase;

class WerkzeugHashTest extends TestCase
{
    public function test_it_verifies_a_werkzeug_pbkdf2_sha256_hash(): void
    {
        $stored = 'pbkdf2:sha256:1000$legacy-salt$4f4219060f99fe92165f1a2a62648ae9c01ad8e4ab9babbf948810dce383e08c';

        $this->assertTrue(WerkzeugHash::verify('CorrectHorse1!', $stored));
        $this->assertFalse(WerkzeugHash::verify('wrong', $stored));
    }

    public function test_it_rejects_malformed_or_unsupported_hashes(): void
    {
        $this->assertFalse(WerkzeugHash::verify('password', 'not-a-werkzeug-hash'));
        $this->assertFalse(WerkzeugHash::verify('password', 'scrypt:15:8:1$salt$deadbeef'));
    }

    public function test_it_verifies_werkzeug_scrypt_hashes_when_the_native_extension_is_installed(): void
    {
        if (! function_exists('scrypt')) {
            $this->markTestSkipped('The PECL scrypt extension is installed in the PHP runtime image.');
        }

        $stored = 'scrypt:32768:8:1$NiNHRwf4$fbb2385efac338c1b5bd8dd8b82a61eebbb994322ab08da2d69436bd6303fc5725484870043fdca5b42d5aed5b5629e58049fa7ee6661fccd87068c2753c5c5b';

        $this->assertTrue(WerkzeugHash::verify('CorrectHorse1!', $stored));
        $this->assertFalse(WerkzeugHash::verify('wrong', $stored));
    }
}
