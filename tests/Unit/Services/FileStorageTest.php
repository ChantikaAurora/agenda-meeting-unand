<?php

declare(strict_types=1);

namespace app\tests\Unit\Services;

use app\services\FileStorage;
use Yii;

/**
 * Regression test untuk pemindahan file ke luar webroot.
 */
final class FileStorageTest extends \Codeception\Test\Unit
{
    public function testDbPathFormat()
    {
        verify(FileStorage::dbPath('notulen', 'abc.pdf'))
            ->equals('uploads/notulen/abc.pdf');
    }

    public function testRandomFilenameHasNoPersonalData()
    {
        $name = FileStorage::randomFilename('png');

        verify($name)->stringEndsWith('.png');
        // Tidak boleh mengandung nomor identitas yang bisa ditebak.
        verify(str_contains($name, '198005152005011002'))->false();
    }

    public function testResolveRejectsTraversal()
    {
        verify(FileStorage::resolve('../../config/db.php'))->null();
        verify(FileStorage::resolve('uploads/../../etc/passwd'))->null();
    }

    public function testResolveRejectsRemoteUrls()
    {
        verify(FileStorage::resolve('https://evil.example.com/x.png'))->null();
        verify(FileStorage::resolve('//evil.example.com/x.png'))->null();
    }

    public function testResolveRejectsEmpty()
    {
        verify(FileStorage::resolve(''))->null();
        verify(FileStorage::resolve(null))->null();
    }

    public function testResolveFindsFileInStorage()
    {
        $dir = FileStorage::dir(FileStorage::CAT_SIGNATURES);
        $file = $dir . DIRECTORY_SEPARATOR . 'test-' . uniqid() . '.png';
        file_put_contents($file, 'dummy');

        try {
            $dbPath = FileStorage::dbPath(FileStorage::CAT_SIGNATURES, basename($file));

            verify(FileStorage::resolve($dbPath))->equals(realpath($file));
            verify(FileStorage::exists($dbPath))->true();
        } finally {
            @unlink($file);
        }
    }

    public function testResolveMissingFileReturnsNull()
    {
        verify(FileStorage::resolve('uploads/notulen/tidak-ada-xyz.pdf'))->null();
    }
}
