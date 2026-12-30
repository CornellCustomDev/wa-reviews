<?php

namespace CornellCustomDev\LaravelStarterKit\CUAuth\Commands;

use CornellCustomDev\LaravelStarterKit\CUAuth\Managers\SamlIdentityManager;
use CornellCustomDev\LaravelStarterKit\CUAuth\Saml\CertStore;
use Exception;
use Illuminate\Console\Command;
use OneLogin\Saml2\IdPMetadataParser;
use OneLogin\Saml2\Settings;

class GenerateKeys extends Command
{
    protected $signature = 'cu-auth:generate-keys {--force : Overwrite keys if they already exist} {--weill : Use Weill Cornell IdP instead of CIT IdP}';

    protected $description = 'Generate public and private keys for SAML authentication, retrieve public key.';

    public function handle(CertStore $certStore): void
    {
        $force = $this->option('force');
        $weill = $this->option('weill');

        $identityManager = new SamlIdentityManager;
        $idpKeys = $identityManager->selectsIdp() ? $identityManager->idpKeys() : [];
        if ($identityManager->selectsIdp()) {
            $this->storeSelectionIdpSettings($certStore, $force, $idpKeys);
        } else {
            $this->storeIdpCert($certStore, $force, $weill);
        }

        $this->storeSpKeys($certStore, $force);

        $this->info('Keys generated successfully.');
    }

    private function storeIdpCert(CertStore $certStore, bool $force, bool $weill): void
    {
        $idpKey = $weill ? 'weill' : 'cornell';
        if ($force || (! $certStore->exists(CertStore::IDP_CERT) && ! $certStore->exists(CertStore::IDP_CERT_MULTI))) {
            // Remove both cert files, since we don't know which one was previously used (single vs multi cert)
            $certStore->delete(CertStore::IDP_CERT);
            $certStore->delete(CertStore::IDP_CERT_MULTI);

            $this->info('Downloading IDP certificate...');
            $idpSettings = $this->getIdpSettings($idpKey);
            if (! empty($idpSettings['x509certMulti'])) {
                $certStore->put(CertStore::IDP_CERT_MULTI, json_encode($idpSettings['x509certMulti'], JSON_PRETTY_PRINT));
            } else {
                $certStore->put(CertStore::IDP_CERT, $idpSettings['x509cert']);
            }
        } else {
            $this->info('IDP certificate already exists.');
        }
    }

    private function storeSelectionIdpSettings(CertStore $certStore, bool $force, array $idpKeys): void
    {
        foreach ($idpKeys as $idpKey) {
            $idpSettingsFile = CertStore::idpSettingsFilename($idpKey);
            if ($force || ! $certStore->exists($idpSettingsFile)) {
                $this->info("Downloading IDP settings for $idpKey...");
                $idpSettings = $this->getIdpSettings($idpKey);
                $this->validateIdpSettings($idpKey, $idpSettings);
                $certStore->put($idpSettingsFile, json_encode($idpSettings, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            } else {
                $this->info("IDP settings for $idpKey already exist.");
            }
        }
    }

    private function storeSpKeys(CertStore $certStore, bool $force): void
    {
        if ($force || ! $certStore->exists(CertStore::SP_KEY) || ! $certStore->exists(CertStore::SP_CERT)) {
            $this->info('Generating service provider key pair...');
            $config = [
                'digest_alg' => 'sha256',
                'private_key_bits' => 2048,
                'private_key_type' => OPENSSL_KEYTYPE_RSA,
            ];

            // Generate a new private key
            $key = openssl_pkey_new($config);
            openssl_pkey_export($key, $privateKey);

            // Generate a certificate signing request (CSR)
            $csr = openssl_csr_new([], $key, $config);

            // Self-sign the CSR to create a certificate valid for 10 years
            $days = (int) now()->diffInDays(now()->addYears(10));
            $certificate = openssl_csr_sign($csr, null, $key, $days, $config);
            openssl_x509_export($certificate, $spCert);

            $certStore->put(CertStore::SP_KEY, $privateKey);
            $certStore->put(CertStore::SP_CERT, $spCert);
        } else {
            $this->info('Service provider key pair already exists.');
        }
    }

    private function getIdpSettings(string $key): array|false
    {
        return app()->runningUnitTests()
            ? [ // Placeholder content for testing
                'entityId' => "https://$key.test/idp",
                'singleSignOnService' => ['url' => "https://$key.test/idp/sso"],
                'x509cert' => "test-$key-idp-cert-contents",
            ]
            : IdPMetadataParser::parseRemoteXML(config("cu-auth.idp_metadata_urls.$key"))['idp'];
    }

    /**
     * Check the entityId, SSO URL, and signing certificate(s) with the PHP SAML Toolkit,
     * so an IdP whose metadata cannot be used is not saved.
     *
     * @throws Exception
     */
    private function validateIdpSettings(string $key, array|false $idpSettings): void
    {
        // Only the SP fields the toolkit requires, so missing SP keys (generated later) don't block this.
        $sp = config('php-saml-toolkit.sp');
        $samlSettings = [
            'sp' => [
                'entityId' => $sp['entityId'],
                'assertionConsumerService' => $sp['assertionConsumerService'],
            ],
            'idp' => $idpSettings,
        ];
        $errors = is_array($idpSettings)
            ? (new Settings($samlSettings, true))->checkIdPSettings($samlSettings)
            : ['idp_metadata_not_found'];
        if (! empty($errors)) {
            $metadataUrl = config("cu-auth.idp_metadata_urls.$key");
            throw new Exception("Invalid IdP settings for $key from $metadataUrl: ".implode(', ', $errors));
        }
    }
}
