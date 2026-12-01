<?php

namespace Tests\Concerns;

/**
 * A throwaway service account key made at runtime (no key file in the repo)
 * and the google_workspace config pointing at it.
 */
trait FakesGoogleServiceAccount
{
    private string $googleKeyPath;

    protected function fakeGoogleServiceAccount(): void
    {
        $cnf = (string) tempnam(sys_get_temp_dir(), 'ossl');
        file_put_contents($cnf, "[req]\ndistinguished_name=dn\n[dn]\n");
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'config' => $cnf]);
        openssl_pkey_export($key, $pem, null, ['config' => $cnf]);
        @unlink($cnf);

        $this->googleKeyPath = (string) tempnam(sys_get_temp_dir(), 'gsa');
        file_put_contents($this->googleKeyPath, json_encode([
            'type' => 'service_account',
            'client_email' => 'scholars-app@example.iam.gserviceaccount.com',
            'client_id' => '1234567890',
            'private_key' => $pem,
        ]));

        config([
            'services.google_workspace.credentials' => $this->googleKeyPath,
            'services.google_workspace.impersonate' => 'admin@olympianscholars.com',
            'services.google_workspace.calendar_id' => 'primary',
            'cache.default' => 'array',
        ]);
    }

    protected function forgetGoogleServiceAccount(): void
    {
        if (isset($this->googleKeyPath)) {
            @unlink($this->googleKeyPath);
        }
    }
}
