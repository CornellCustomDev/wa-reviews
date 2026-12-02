<?php

namespace CornellCustomDev\LaravelStarterKit\CUAuth\Saml;

use Exception;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToReadFile;

/**
 * Reads and writes the SAML key, certificate, and IdP settings files on the disk and path
 * in config('cu-auth.cert_disk') and config('cu-auth.cert_path'). When cert_disk is not set,
 * the application's default filesystem disk is used.
 */
class CertStore
{
    public const string SP_KEY = 'sp_key.pem';

    public const string SP_CERT = 'sp_cert.pem';

    public const string IDP_CERT = 'idp_cert.pem';

    public const string IDP_CERT_MULTI = 'idp_cert_multi.json';

    /**
     * Name of the settings file for an IdP users can choose, keyed as in config('cu-auth.idp_metadata_urls').
     */
    public static function idpSettingsFilename(string $idpKey): string
    {
        return 'idp_'.$idpKey.'.json';
    }

    /**
     * Contents of the file, or null if it does not exist, is empty, or cannot be read.
     */
    public function get(string $filename): ?string
    {
        try {
            $contents = $this->disk()->get($this->path($filename));
        } catch (UnableToReadFile) {
            // A disk with 'throw' => true; without it, the disk returns null.
            $contents = null;
        }

        return $contents ?: null;
    }

    /**
     * Whether the file is on the disk. Unlike get(), a disk that cannot be reached is an
     * error and not a missing file, so that a key pair is not replaced because of it.
     */
    public function exists(string $filename): bool
    {
        return $this->disk()->exists($this->path($filename));
    }

    /**
     * @throws Exception if the file cannot be written
     */
    public function put(string $filename, string $contents): void
    {
        if (! $this->disk()->put($this->path($filename), $contents)) {
            throw new Exception("Unable to write $filename to the SAML cert disk.");
        }
    }

    /**
     * @throws Exception if the file cannot be deleted
     */
    public function delete(string $filename): void
    {
        if (! $this->disk()->delete($this->path($filename))) {
            throw new Exception("Unable to delete $filename from the SAML cert disk.");
        }
    }

    /**
     * @throws Exception if the disk or the directory is configured as public, or the path has . or .. segments
     */
    private function disk(): Filesystem
    {
        $diskName = config('cu-auth.cert_disk') ?: config('filesystems.default');

        if (empty($diskName)) {
            throw new Exception('No SAML cert disk: set cu-auth.cert_disk or a default filesystem disk.');
        }

        $this->ensureNotPublic($diskName, (array) config("filesystems.disks.$diskName"), $this->directory());

        return Storage::disk($diskName);
    }

    /**
     * Path of the file within the disk.
     */
    private function path(string $filename): string
    {
        $directory = $this->directory();

        return $directory === '' ? $filename : $directory.'/'.$filename;
    }

    private function directory(): string
    {
        return trim($this->normalizePath((string) config('cu-auth.cert_path')), '/');
    }

    /**
     * The SP private key must not be publicly readable. This checks what the app's config
     * says: a disk with public visibility, or a local directory within public/ or
     * storage/app/public. It cannot see how a bucket is set up at the storage provider.
     *
     * @throws Exception
     */
    private function ensureNotPublic(string $diskName, array $diskConfig, string $directory): void
    {
        $isPublic = ($diskConfig['visibility'] ?? null) === 'public';

        if (! $isPublic && ($diskConfig['driver'] ?? null) === 'local') {
            $localDirectory = $this->normalizePath(($diskConfig['root'] ?? '').'/'.$directory);

            // These are resolved when the disk is used, so the path could lead somewhere else.
            $segments = explode('/', $localDirectory);
            if (in_array('.', $segments, true) || in_array('..', $segments, true)) {
                throw new Exception('The SAML cert disk root and path must not contain "." or ".." path segments.');
            }

            foreach ([public_path(), storage_path('app/public')] as $publicPath) {
                $isPublic = $isPublic || str_starts_with($localDirectory.'/', $this->normalizePath($publicPath).'/');
            }
        }

        if ($isPublic) {
            $disk = config('cu-auth.cert_disk')
                ? "the \"$diskName\" disk"
                : "the \"$diskName\" disk (the default filesystem disk, since cu-auth.cert_disk is not set)";

            throw new Exception(
                'The SAML cert files include the SP private key, so they cannot be kept in a public location, '
                ."and the cert path on $disk is public. "
                .'Set cu-auth.cert_disk and cu-auth.cert_path to a disk and path that are not public.'
            );
        }
    }

    private function normalizePath(string $path): string
    {
        return rtrim(str_replace('\\', '/', $path), '/');
    }
}
