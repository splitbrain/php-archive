<?php /** @noinspection PhpUnhandledExceptionInspection */

namespace splitbrain\PHPArchive;

use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\TestCase;

class TarTestCase extends TestCase
{
    /** @var int callback counter */
    protected $counter = 0;

    /**
     * file extensions that several tests use
     */
    protected $extensions = array('tar');

    /** @inheritdoc */
    protected function setUp(): void
    {
        parent::setUp();
        if (extension_loaded('zlib')) {
            $this->extensions[] = 'tgz';
            $this->extensions[] = 'tar.gz';
        }
        if (extension_loaded('bz2')) {
            $this->extensions[] = 'tbz';
            $this->extensions[] = 'tar.bz2';
        }
        vfsStream::setup('home_root_path');
    }

    /** @inheritdoc */
    protected function tearDown(): void
    {
        parent::tearDown();
        $this->extensions[] = null;
    }

    /**
     * Returns the current dir with Linux style separator (/)
     *
     * This makes it easier to run the tests on Windows as well.
     *
     * @return string
     */
    protected function getDir()
    {
        return str_replace('\\', '/', __DIR__);
    }

    /**
     * Callback check function
     * @param FileInfo $fileinfo
     */
    public function increaseCounter($fileinfo)
    {
        $this->assertInstanceOf('\\splitbrain\\PHPArchive\\FileInfo', $fileinfo);
        $this->counter++;
    }

    /*
     * dependency for tests needing zlib extension to pass
     */
    public function testExtZlibIsInstalled()
    {
        $this->assertTrue(function_exists('gzopen'));
    }

    /*
     * dependency for tests needing bz2 extension to pass
     */
    public function testExtBz2IsInstalled()
    {
        $this->assertTrue(function_exists('bzopen'));
    }

    public function testTarFileIsNotExisted()
    {
        $this->expectException(ArchiveIOException::class);
        $tar = new Tar();
        $tar->open('non_existed_file.tar');
    }

    /**
     * simple test that checks that the given filenames and contents can be grepped from
     * the uncompressed tar stream
     *
     * No check for format correctness
     */
    public function testCreateDynamic()
    {
        $tar = new Tar();

        $dir = $this->getDir() . '/tar';
        $tdir = ltrim($dir, '/');

        $tar->create();
        $tar->addFile("$dir/testdata1.txt");
        $tar->addFile("$dir/foobar/testdata2.txt", 'noway/testdata2.txt');
        $tar->addData('another/testdata3.txt', 'testcontent3');

        $data = $tar->getArchive();

        $this->assertTrue(strpos($data, 'testcontent1') !== false, 'Content in TAR');
        $this->assertTrue(strpos($data, 'testcontent2') !== false, 'Content in TAR');
        $this->assertTrue(strpos($data, 'testcontent3') !== false, 'Content in TAR');

        // fullpath might be too long to be stored as full path FS#2802
        $this->assertTrue(strpos($data, "$tdir") !== false, 'Path in TAR');
        $this->assertTrue(strpos($data, "testdata1.txt") !== false, 'File in TAR');

        $this->assertTrue(strpos($data, 'noway/testdata2.txt') !== false, 'Path in TAR');
        $this->assertTrue(strpos($data, 'another/testdata3.txt') !== false, 'Path in TAR');

        // fullpath might be too long to be stored as full path FS#2802
        $this->assertTrue(strpos($data, "$tdir/foobar") === false, 'Path not in TAR');
        $this->assertTrue(strpos($data, "foobar.txt") === false, 'File not in TAR');

        $this->assertTrue(strpos($data, "foobar") === false, 'Path not in TAR');
    }

    /**
     * simple test that checks that the given filenames and contents can be grepped from the
     * uncompressed tar file
     *
     * No check for format correctness
     */
    public function testCreateFile()
    {
        $tar = new Tar();

        $dir = $this->getDir() . '/tar';
        $tdir = ltrim($dir, '/');
        $tmp = vfsStream::url('home_root_path/test.tar');

        $tar->create($tmp);
        $tar->addFile("$dir/testdata1.txt");
        $tar->addFile("$dir/foobar/testdata2.txt", 'noway/testdata2.txt');
        $tar->addData('another/testdata3.txt', 'testcontent3');
        $tar->close();

        $this->assertTrue(filesize($tmp) > 30); //arbitrary non-zero number
        $data = file_get_contents($tmp);

        $this->assertTrue(strpos($data, 'testcontent1') !== false, 'Content in TAR');
        $this->assertTrue(strpos($data, 'testcontent2') !== false, 'Content in TAR');
        $this->assertTrue(strpos($data, 'testcontent3') !== false, 'Content in TAR');

        // fullpath might be too long to be stored as full path FS#2802
        $this->assertTrue(strpos($data, "$tdir") !== false, "Path in TAR '$tdir'");
        $this->assertTrue(strpos($data, "testdata1.txt") !== false, 'File in TAR');

        $this->assertTrue(strpos($data, 'noway/testdata2.txt') !== false, 'Path in TAR');
        $this->assertTrue(strpos($data, 'another/testdata3.txt') !== false, 'Path in TAR');

        // fullpath might be too long to be stored as full path FS#2802
        $this->assertTrue(strpos($data, "$tdir/foobar") === false, 'Path not in TAR');
        $this->assertTrue(strpos($data, "foobar.txt") === false, 'File not in TAR');

        $this->assertTrue(strpos($data, "foobar") === false, 'Path not in TAR');
    }

    /**
     * List the contents of the prebuilt TAR files
     */
    public function testTarcontent()
    {
        $dir = $this->getDir() . '/tar';

        foreach ($this->extensions as $ext) {
            $tar = new Tar();
            $file = "$dir/test.$ext";

            $tar->open($file);
            /** @var FileInfo[] $content */
            $content = $tar->contents();

            $this->assertCount(4, $content, "Contents of $file");
            $this->assertEquals('tar/testdata1.txt', $content[1]->getPath(), "Contents of $file");
            $this->assertEquals(13, $content[1]->getSize(), "Contents of $file");

            $this->assertEquals('tar/foobar/testdata2.txt', $content[3]->getPath(), "Contents of $file");
            $this->assertEquals(13, $content[3]->getSize(), "Contents of $file");
        }
    }

    /**
     * Create an archive and unpack it again
     */
    public function testDogfood()
    {
        foreach ($this->extensions as $ext) {
            $input = glob($this->getDir() . '/../src/*');
            $archive = sys_get_temp_dir() . '/dwtartest' . md5(time()) . '.' . $ext;
            $extract = sys_get_temp_dir() . '/dwtartest' . md5(time() + 1);

            $this->counter = 0;
            $tar = new Tar();
            $tar->setCallback(array($this, 'increaseCounter'));
            $tar->create($archive);
            foreach ($input as $path) {
                $file = basename($path);
                $tar->addFile($path, $file);
            }
            $tar->close();
            $this->assertFileExists($archive);
            $this->assertEquals(count($input), $this->counter);

            $this->counter = 0;
            $tar = new Tar();
            $tar->setCallback(array($this, 'increaseCounter'));
            $tar->open($archive);
            $tar->extract($extract, '', '/FileInfo\\.php/', '/.*\\.php/');

            $this->assertFileExists("$extract/Tar.php");
            $this->assertFileExists("$extract/Zip.php");
            $this->assertFileNotExists("$extract/FileInfo.php");

            $this->assertEquals(count($input) - 1, $this->counter);

            $this->nativeCheck($archive, $ext);

            self::RDelete($extract);
            unlink($archive);
        }
    }

    /**
     * Test the given archive with a native tar installation (if available)
     *
     * @param $archive
     * @param $ext
     */
    protected function nativeCheck($archive, $ext)
    {
        if (!is_executable('/usr/bin/tar')) {
            return;
        }

        $switch = array(
            'tar' => '-tf',
            'tgz' => '-tzf',
            'tar.gz' => '-tzf',
            'tbz' => '-tjf',
            'tar.bz2' => '-tjf',
        );
        $arg = $switch[$ext];
        $archive = escapeshellarg($archive);

        $return = 0;
        $output = array();
        $ok = exec("/usr/bin/tar $arg $archive 2>&1 >/dev/null", $output, $return);
        $output = join("\n", $output);

        $this->assertNotFalse($ok, "native tar execution for $archive failed:\n$output");
        $this->assertSame(0, $return, "native tar execution for $archive had non-zero exit code $return:\n$output");
        $this->assertSame('', $output, "native tar execution for $archive had non-empty output:\n$output");
    }

    /**
     * Extract the prebuilt tar files
     */
    public function testTarExtract()
    {
        $dir = $this->getDir() . '/tar';
        $out = sys_get_temp_dir() . '/dwtartest' . md5(time());

        foreach ($this->extensions as $ext) {
            $tar = new Tar();
            $file = "$dir/test.$ext";

            $tar->open($file);
            $tar->extract($out);

            clearstatcache();

            $this->assertFileExists($out . '/tar/testdata1.txt', "Extracted $file");
            $this->assertEquals(13, filesize($out . '/tar/testdata1.txt'), "Extracted $file");

            $this->assertFileExists($out . '/tar/foobar/testdata2.txt', "Extracted $file");
            $this->assertEquals(13, filesize($out . '/tar/foobar/testdata2.txt'), "Extracted $file");

            self::RDelete($out);
        }
    }

    /**
     * Extract the prebuilt tar files with component stripping
     */
    public function testCompStripExtract()
    {
        $dir = $this->getDir() . '/tar';
        $out = sys_get_temp_dir() . '/dwtartest' . md5(time());

        foreach ($this->extensions as $ext) {
            $tar = new Tar();
            $file = "$dir/test.$ext";

            $tar->open($file);
            $tar->extract($out, 1);

            clearstatcache();

            $this->assertFileExists($out . '/testdata1.txt', "Extracted $file");
            $this->assertEquals(13, filesize($out . '/testdata1.txt'), "Extracted $file");

            $this->assertFileExists($out . '/foobar/testdata2.txt', "Extracted $file");
            $this->assertEquals(13, filesize($out . '/foobar/testdata2.txt'), "Extracted $file");

            self::RDelete($out);
        }
    }

    /**
     * Extract the prebuilt tar files with prefix stripping
     */
    public function testPrefixStripExtract()
    {
        $dir = $this->getDir() . '/tar';
        $out = sys_get_temp_dir() . '/dwtartest' . md5(time());

        foreach ($this->extensions as $ext) {
            $tar = new Tar();
            $file = "$dir/test.$ext";

            $tar->open($file);
            $tar->extract($out, 'tar/foobar/');

            clearstatcache();

            $this->assertFileExists($out . '/tar/testdata1.txt', "Extracted $file");
            $this->assertEquals(13, filesize($out . '/tar/testdata1.txt'), "Extracted $file");

            $this->assertFileExists($out . '/testdata2.txt', "Extracted $file");
            $this->assertEquals(13, filesize($out . '/testdata2.txt'), "Extracted $file");

            self::RDelete($out);
        }
    }

    /**
     * Extract the prebuilt tar files with include regex
     */
    public function testIncludeExtract()
    {
        $dir = $this->getDir() . '/tar';
        $out = sys_get_temp_dir() . '/dwtartest' . md5(time());

        foreach ($this->extensions as $ext) {
            $tar = new Tar();
            $file = "$dir/test.$ext";

            $tar->open($file);
            $tar->extract($out, '', '', '/\/foobar\//');

            clearstatcache();

            $this->assertFileNotExists($out . '/tar/testdata1.txt', "Extracted $file");

            $this->assertFileExists($out . '/tar/foobar/testdata2.txt', "Extracted $file");
            $this->assertEquals(13, filesize($out . '/tar/foobar/testdata2.txt'), "Extracted $file");

            self::RDelete($out);
        }
    }

    /**
     * Extract the prebuilt tar files with exclude regex
     */
    public function testExcludeExtract()
    {
        $dir = $this->getDir() . '/tar';
        $out = sys_get_temp_dir() . '/dwtartest' . md5(time());

        foreach ($this->extensions as $ext) {
            $tar = new Tar();
            $file = "$dir/test.$ext";

            $tar->open($file);
            $tar->extract($out, '', '/\/foobar\//');

            clearstatcache();

            $this->assertFileExists($out . '/tar/testdata1.txt', "Extracted $file");
            $this->assertEquals(13, filesize($out . '/tar/testdata1.txt'), "Extracted $file");

            $this->assertFileNotExists($out . '/tar/foobar/testdata2.txt', "Extracted $file");

            self::RDelete($out);
        }
    }

    /**
     * Check the extension to compression guesser
     */
    public function testFileType()
    {
        $tar = new Tar();
        $this->assertEquals(Tar::COMPRESS_NONE, $tar->filetype('foo'));
        $this->assertEquals(Tar::COMPRESS_GZIP, $tar->filetype('foo.tgz'));
        $this->assertEquals(Tar::COMPRESS_GZIP, $tar->filetype('foo.tGZ'));
        $this->assertEquals(Tar::COMPRESS_GZIP, $tar->filetype('foo.tar.GZ'));
        $this->assertEquals(Tar::COMPRESS_GZIP, $tar->filetype('foo.tar.gz'));
        $this->assertEquals(Tar::COMPRESS_BZIP, $tar->filetype('foo.tbz'));
        $this->assertEquals(Tar::COMPRESS_BZIP, $tar->filetype('foo.tBZ'));
        $this->assertEquals(Tar::COMPRESS_BZIP, $tar->filetype('foo.tar.BZ2'));
        $this->assertEquals(Tar::COMPRESS_BZIP, $tar->filetype('foo.tar.bz2'));

        $dir = $this->getDir() . '/tar';
        $this->assertEquals(Tar::COMPRESS_NONE, $tar->filetype("$dir/test.tar"));
        $this->assertEquals(Tar::COMPRESS_GZIP, $tar->filetype("$dir/test.tgz"));
        $this->assertEquals(Tar::COMPRESS_BZIP, $tar->filetype("$dir/test.tbz"));
        $this->assertEquals(Tar::COMPRESS_NONE, $tar->filetype("$dir/test.tar.guess"));
        $this->assertEquals(Tar::COMPRESS_GZIP, $tar->filetype("$dir/test.tgz.guess"));
        $this->assertEquals(Tar::COMPRESS_BZIP, $tar->filetype("$dir/test.tbz.guess"));
    }

    /**
     * @depends testExtZlibIsInstalled
     */
    public function testLongPathExtract()
    {
        $dir = $this->getDir() . '/tar';
        $out = vfsStream::url('home_root_path/dwtartest' . md5(time()));

        foreach (array('ustar', 'gnu') as $format) {
            $tar = new Tar();
            $tar->open("$dir/longpath-$format.tgz");
            $tar->extract($out);

            $this->assertFileExists(
                $out . '/1234567890/1234567890/1234567890/1234567890/1234567890/1234567890/1234567890/1234567890/1234567890/1234567890/1234567890/1234567890/test.txt'
            );
        }
    }

    /**
     * A pax global extended header is metadata and should not show up as an entry
     */
    public function testPaxGlobalHeader()
    {
        $dir = $this->getDir() . '/tar';
        $out = vfsStream::url('home_root_path/dwtartest' . md5(time()));

        $tar = new Tar();
        $tar->open("$dir/pax-global.tar");
        $content = $tar->contents();

        $this->assertCount(1, $content);
        $this->assertEquals('testdata1.txt', $content[0]->getPath());

        $tar = new Tar();
        $tar->open("$dir/pax-global.tar");
        $tar->extract($out);

        clearstatcache();

        $this->assertFileNotExists($out . '/pax_global_header');
        $this->assertFileExists($out . '/testdata1.txt');
        $this->assertEquals("testcontent1\n", file_get_contents($out . '/testdata1.txt'));
    }

    /**
     * Old v7 archives use a NUL byte as typeflag for regular files
     */
    public function testV7Extract()
    {
        $dir = $this->getDir() . '/tar';
        $out = vfsStream::url('home_root_path/dwtartest' . md5(time()));

        $tar = new Tar();
        $tar->open("$dir/v7.tar");
        $content = $tar->contents();

        $this->assertCount(1, $content);
        $this->assertFalse($content[0]->getIsdir());

        $tar = new Tar();
        $tar->open("$dir/v7.tar");
        $tar->extract($out);

        clearstatcache();

        $this->assertEquals("testcontent1\n", file_get_contents($out . '/testdata1.txt'));
    }

    /**
     * Symlinks can not be created, they are skipped instead of being mistaken for directories
     */
    public function testSymlinkExtract()
    {
        $dir = $this->getDir() . '/tar';
        $out = vfsStream::url('home_root_path/dwtartest' . md5(time()));

        $tar = new Tar();
        $tar->open("$dir/symlink.tar");
        $content = $tar->contents();

        $this->assertCount(1, $content);
        $this->assertEquals('testdata1.txt', $content[0]->getPath());

        $tar = new Tar();
        $tar->open("$dir/symlink.tar");
        $tar->extract($out);

        clearstatcache();

        $this->assertFileNotExists($out . '/link.txt');
        $this->assertEquals("testcontent1\n", file_get_contents($out . '/testdata1.txt'));
    }

    /**
     * A file name too long for the entry's own header is taken from the pax records
     */
    public function testPaxLongPath()
    {
        $dir = $this->getDir() . '/tar';
        $out = vfsStream::url('home_root_path/dwtartest' . md5(time()));
        $path = 'тестовый-каталог/ä-слайд-150x150-длинное-имя-файла-которое-не-влезает-в-ustar-заголовок.jpg';

        $tar = new Tar();
        $tar->open("$dir/pax-longpath.tar");
        $content = $tar->contents();

        $this->assertCount(3, $content);
        $this->assertEquals('', $content[0]->getPath()); // the archive root itself
        $this->assertEquals('тестовый-каталог', $content[1]->getPath());
        $this->assertEquals($path, $content[2]->getPath());

        $tar = new Tar();
        $tar->open("$dir/pax-longpath.tar");
        $tar->extract($out);

        clearstatcache();

        $this->assertEquals("testcontent1\n", file_get_contents("$out/$path"));
    }

    /**
     * Pax records describe the entry following them, a global header describes all entries
     */
    public function testPaxRecords()
    {
        $dir = $this->getDir() . '/tar';
        $out = vfsStream::url('home_root_path/dwtartest' . md5(time()));
        $path = 'тестовый-каталог/ä-слайд-очень-длинное-имя-файла-не-влезающее-в-ustar.jpg';

        $tar = new Tar();
        $tar->open("$dir/pax-fields.tar");
        $content = $tar->contents();

        $this->assertCount(2, $content);

        // this entry has no records of its own and inherits the global ones
        $this->assertEquals('plain.txt', $content[0]->getPath());
        $this->assertEquals('globaluser', $content[0]->getOwner());
        $this->assertEquals('globalgroup', $content[0]->getGroup());
        $this->assertEquals(999, $content[0]->getUid());
        $this->assertEquals(222, $content[0]->getGid()); // no record, taken from the header
        $this->assertEquals(1400000000, $content[0]->getMtime());

        // the records of this entry win over its header and over the global ones
        $this->assertEquals($path, $content[1]->getPath());
        $this->assertEquals(13, $content[1]->getSize()); // its header says 0
        $this->assertEquals(1500000000, $content[1]->getMtime()); // fractional in the record
        $this->assertEquals(1234, $content[1]->getUid());
        $this->assertEquals(333, $content[1]->getGid());
        $this->assertEquals('globaluser', $content[1]->getOwner());
        $this->assertEquals('', $content[1]->getGroup()); // an empty record deletes the value

        $tar = new Tar();
        $tar->open("$dir/pax-fields.tar");
        $tar->extract($out);

        clearstatcache();

        $this->assertEquals("testcontent1\n", file_get_contents($out . '/plain.txt'));
        $this->assertEquals("testcontent2\n", file_get_contents("$out/$path"));
    }

    /**
     * A long run of pax global headers must be processed in linear time
     *
     * Each global header used to rebuild the whole map of accumulated global records, which is
     * quadratic in the number of headers. A hostile archive could spend minutes of CPU on a few
     * compressed megabytes. The generated archive below needs about ten seconds on the quadratic
     * code and about one once the records are assigned in place, so the time limit tells the two
     * apart while staying clear of the linear runtime on a slow machine.
     */
    public function testPaxGlobalHeaderIsLinear()
    {
        $count = 64000;
        $gzip = extension_loaded('zlib');

        // build the archive: $count pax global headers each adding one distinct record, the last
        // one setting the owner, followed by a single regular file that inherits it. It is written
        // gzip compressed when possible so the near identical headers stay a small fixture on disk
        $file = tempnam(sys_get_temp_dir(), 'paxlin');
        $fh = $gzip ? gzopen($file, 'wb1') : fopen($file, 'wb');
        $write = $gzip ? 'gzwrite' : 'fwrite';
        for ($i = 0; $i < $count; $i++) {
            $record = $this->makePaxRecord('key' . $i, 'value' . $i);
            $write($fh, $this->makeTarBlock('globalheader', $record, 'g'));
        }
        $write($fh, $this->makeTarBlock('owner', $this->makePaxRecord('uname', 'theowner'), 'g'));
        $write($fh, $this->makeTarBlock('plain.txt', "hello\n", '0'));
        $write($fh, str_repeat("\0", 1024));
        $gzip ? gzclose($fh) : fclose($fh);

        $start = microtime(true);
        $tar = new Tar();
        $tar->open($file);
        $content = $tar->contents();
        $elapsed = microtime(true) - $start;

        unlink($file);

        // the global headers are metadata, only the regular file is an entry, and it inherits
        // the last global record, proving the in-place assignment keeps the behaviour
        $this->assertCount(1, $content);
        $this->assertEquals('plain.txt', $content[0]->getPath());
        $this->assertEquals('theowner', $content[0]->getOwner());

        // the quadratic code needs roughly ten seconds here and grows with the square of the
        // header count, the in-place assignment needs about one; the generous limit tells them
        // apart without being flaky on a slow machine
        $this->assertLessThan(
            5,
            $elapsed,
            'Processing pax global headers took too long, it is no longer linear'
        );
    }

    /**
     * Build a single pax record in its "<length> <keyword>=<value>\n" wire format
     *
     * @param string $keyword
     * @param string $value
     * @return string
     */
    protected function makePaxRecord($keyword, $value)
    {
        // the declared length counts the whole record including the length digits themselves,
        // so grow the candidate until it is self-consistent
        $body = $keyword . '=' . $value . "\n";
        $length = strlen($body);
        do {
            $length++;
            $total = strlen((string)$length) + 1 + strlen($body);
        } while ($total !== $length);
        return $length . ' ' . $body;
    }

    /**
     * Build a single 512 byte ustar block with a valid checksum, plus the padded data blocks
     *
     * @param string $name the entry name
     * @param string $data the entry data
     * @param string $typeflag the ustar type flag
     * @return string
     */
    protected function makeTarBlock($name, $data, $typeflag)
    {
        $header = pack('a100', $name)
            . pack('a8', sprintf("%07o", 0644))
            . pack('a8', sprintf("%07o", 0))
            . pack('a8', sprintf("%07o", 0))
            . pack('a12', sprintf("%011o", strlen($data)))
            . pack('a12', sprintf("%011o", 0))
            . pack('a8', '        ')
            . pack('a1', $typeflag)
            . pack('a100', '')
            . pack('a6', 'ustar')
            . pack('a2', '00')
            . pack('a32', '')
            . pack('a32', '')
            . pack('a8', '')
            . pack('a8', '')
            . pack('a155', '')
            . pack('a12', '');
        $checksum = 0;
        for ($i = 0; $i < 512; $i++) {
            $checksum += ord($header[$i]);
        }
        $header = substr_replace($header, pack('a8', sprintf("%06o\0 ", $checksum)), 148, 8);

        $padding = (512 - (strlen($data) % 512)) % 512;
        return $header . $data . str_repeat("\0", $padding);
    }

    /**
     * Pax extended headers are metadata and should not show up as entries
     */
    public function testPaxExtendedHeader()
    {
        $dir = $this->getDir() . '/tar';
        $out = vfsStream::url('home_root_path/dwtartest' . md5(time()));

        $tar = new Tar();
        $tar->open("$dir/pax-posix.tar");
        $content = $tar->contents();

        $this->assertCount(2, $content);
        $this->assertEquals('', $content[0]->getPath()); // the archive root itself
        $this->assertEquals('testdata1.txt', $content[1]->getPath());

        $tar = new Tar();
        $tar->open("$dir/pax-posix.tar");
        $tar->extract($out);

        clearstatcache();

        $this->assertFileNotExists($out . '/PaxHeaders');
        $this->assertEquals("testcontent1\n", file_get_contents($out . '/testdata1.txt'));
    }

    // FS#1442
    public function testCreateLongFile()
    {
        $tar = new Tar();
        $tar->setCompression(0);
        $tmp = vfsStream::url('home_root_path/dwtartest');

        $path = '0123456789012345678901234567890123456789012345678901234567890123456789012345678901234567890123456789.txt';

        $tar->create($tmp);
        $tar->addData($path, 'testcontent1');
        $tar->close();

        $this->assertTrue(filesize($tmp) > 30); //arbitrary non-zero number
        $data = file_get_contents($tmp);

        // We should find the complete path and a longlink entry
        $this->assertTrue(strpos($data, 'testcontent1') !== false, 'content in TAR');
        $this->assertTrue(strpos($data, $path) !== false, 'path in TAR');
        $this->assertTrue(strpos($data, '@LongLink') !== false, '@LongLink in TAR');
    }

    public function testCreateLongPathTar()
    {
        $tar = new Tar();
        $tar->setCompression(0);
        $tmp = vfsStream::url('home_root_path/dwtartest');

        $path = '';
        for ($i = 0; $i < 11; $i++) {
            $path .= '1234567890/';
        }
        $path = rtrim($path, '/');

        $tar->create($tmp);
        $tar->addData("$path/test.txt", 'testcontent1');
        $tar->close();

        $this->assertTrue(filesize($tmp) > 30); //arbitrary non-zero number
        $data = file_get_contents($tmp);

        // We should find the path and filename separated, no longlink entry
        $this->assertTrue(strpos($data, 'testcontent1') !== false, 'content in TAR');
        $this->assertTrue(strpos($data, 'test.txt') !== false, 'filename in TAR');
        $this->assertTrue(strpos($data, $path) !== false, 'path in TAR');
        $this->assertFalse(strpos($data, "$path/test.txt") !== false, 'full filename in TAR');
        $this->assertFalse(strpos($data, '@LongLink') !== false, '@LongLink in TAR');
    }

    public function testCreateLongPathGnu()
    {
        $tar = new Tar();
        $tar->setCompression(0);
        $tmp = vfsStream::url('home_root_path/dwtartest');

        $path = '';
        for ($i = 0; $i < 20; $i++) {
            $path .= '1234567890/';
        }
        $path = rtrim($path, '/');

        $tar->create($tmp);
        $tar->addData("$path/test.txt", 'testcontent1');
        $tar->close();

        $this->assertTrue(filesize($tmp) > 30); //arbitrary non-zero number
        $data = file_get_contents($tmp);

        // We should find the complete path/filename and a longlink entry
        $this->assertTrue(strpos($data, 'testcontent1') !== false, 'content in TAR');
        $this->assertTrue(strpos($data, 'test.txt') !== false, 'filename in TAR');
        $this->assertTrue(strpos($data, $path) !== false, 'path in TAR');
        $this->assertTrue(strpos($data, "$path/test.txt") !== false, 'full filename in TAR');
        $this->assertTrue(strpos($data, '@LongLink') !== false, '@LongLink in TAR');
    }

    /**
     * Extract a tarbomomb
     * @depends testExtZlibIsInstalled
     */
    public function testTarBomb()
    {
        $dir = $this->getDir() . '/tar';
        $out = vfsStream::url('home_root_path/dwtartest' . md5(time()));

        $tar = new Tar();

        $tar->open("$dir/tarbomb.tgz");
        $tar->extract($out);

        clearstatcache();

        $this->assertFileExists(
            $out . '/AAAAAAAAAAAAAAAAA/BBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBB.txt'
        );
    }

    /**
     * A single zero file should be just a header block + the footer
     */
    public function testZeroFile()
    {
        $dir = $this->getDir() . '/tar';
        $tar = new Tar();
        $tar->setCompression(0);
        $tar->create();
        $tar->addFile("$dir/zero.txt", 'zero.txt');
        $file = $tar->getArchive();

        $this->assertEquals(512 * 3, strlen($file)); // 1 header block + 2 footer blocks
    }

    public function testZeroData()
    {
        $tar = new Tar();
        $tar->setCompression(0);
        $tar->create();
        $tar->addData('zero.txt', '');
        $file = $tar->getArchive();

        $this->assertEquals(512 * 3, strlen($file)); // 1 header block + 2 footer blocks
    }

    /**
     * Add a zero byte file to a tar and extract it again
     */
    public function testZeroByteFile()
    {
        $archive = sys_get_temp_dir() . '/dwziptest' . md5(time()) . '.zip';
        $extract = sys_get_temp_dir() . '/dwziptest' . md5(time() + 1);

        $tar = new Tar();
        $tar->create($archive);
        $tar->addFile($this->getDir() . '/zip/zero.txt', 'foo/zero.txt');
        $tar->close();
        $this->assertFileExists($archive);

        $tar = new Tar();
        $tar->open($archive);
        $contents = $tar->contents();

        $this->assertEquals(1, count($contents));
        $this->assertEquals('foo/zero.txt', ($contents[0])->getPath());

        $tar = new Tar();
        $tar->open($archive);
        $tar->extract($extract);
        $tar->close();

        $this->assertFileExists("$extract/foo/zero.txt");
        $this->assertEquals(0, filesize("$extract/foo/zero.txt"));

        self::RDelete($extract);
        unlink($archive);
    }

    /**
     * A file of exactly one block should be just a header block + data block + the footer
     */
    public function testBlockFile()
    {
        $dir = $this->getDir() . '/tar';
        $tar = new Tar();
        $tar->setCompression(0);
        $tar->create();
        $tar->addFile("$dir/block.txt", 'block.txt');
        $file = $tar->getArchive();

        $this->assertEquals(512 * 4, strlen($file)); // 1 header block + data block + 2 footer blocks
    }

    public function testBlockData()
    {
        $tar = new Tar();
        $tar->setCompression(0);
        $tar->create();
        $tar->addData('block.txt', str_pad('', 512, 'x'));
        $file = $tar->getArchive();

        $this->assertEquals(512 * 4, strlen($file)); // 1 header block + data block + 2 footer blocks
    }

    /**
     * @depends testExtZlibIsInstalled
     */
    public function testGzipIsValid()
    {
        foreach (['tgz', 'tar.gz'] as $ext) {
            $input = glob($this->getDir() . '/../src/*');
            $archive = sys_get_temp_dir() . '/dwtartest' . md5(time()) . '.' . $ext;
            $extract = sys_get_temp_dir() . '/dwtartest' . md5(time() + 1);

            $tar = new Tar();
            $tar->setCompression(9, Tar::COMPRESS_GZIP);
            $tar->create();
            foreach ($input as $path) {
                $file = basename($path);
                $tar->addFile($path, $file);
            }
            $tar->save($archive);
            $this->assertFileExists($archive);

            try {
                $phar = new \PharData($archive);
                $phar->extractTo($extract);
            } catch(\Exception $e) {
            };

            $this->assertFileExists("$extract/Tar.php");
            $this->assertFileExists("$extract/Zip.php");

            $this->nativeCheck($archive, $ext);

            self::RDelete($extract);
            unlink($archive);
        }
    }

    public function testContentsWithInvalidArchiveStream()
    {
        $this->expectException(ArchiveIOException::class);
        $tar = new Tar();
        $tar->contents();
    }

    public function testExtractWithInvalidOutDir()
    {
        $this->expectException(ArchiveIOException::class);
        $dir = $this->getDir() . '/tar';
        // Fails on Linux and Windows.
        $out = '/root/invalid_out_dir:';

        $tar = new Tar();

        $tar->open("$dir/tarbomb.tgz");
        $tar->extract($out);
    }

    public function testExtractWithArchiveStreamIsClosed()
    {
        $this->expectException(ArchiveIOException::class);
        $dir = $this->getDir() . '/tar';
        $out = '/root/invalid_out_dir';

        $tar = new Tar();

        $tar->open("$dir/tarbomb.tgz");
        $tar->close();
        $tar->extract($out);
    }

    public function testCreateWithInvalidFile()
    {
        $this->expectException(ArchiveIOException::class);
        $dir = $this->getDir() . '/tar';
        $tar = new Tar();

        $tar->open("$dir/tarbomb.tgz");
        $tar->create('/root/invalid_file:');
    }

    public function testAddFileWithArchiveStreamIsClosed()
    {
        $this->expectException(ArchiveIOException::class);
        $archive = sys_get_temp_dir() . '/dwtartest' . md5(time()) . '.tar';

        $tar = new Tar();
        $tar->create($archive);
        $tar->close();
        $tar->addFile('archive_file', false);
    }

    public function testAddFileWithInvalidFile()
    {
        $this->expectException(FileInfoException::class);
        $archive = sys_get_temp_dir() . '/dwtartest' . md5(time()) . '.tar';

        $tar = new Tar();
        $tar->create($archive);
        $tar->addFile('archive_file', 'a-non-existing-file.txt');
    }

    public function testAddDataWithArchiveStreamIsClosed()
    {
        $this->expectException(ArchiveIOException::class);
        $archive = sys_get_temp_dir() . '/dwtartest' . md5(time()) . '.tar';

        $tar = new Tar();
        $tar->create($archive);
        $tar->close();
        $tar->addData(false, '');
    }

    public function testCloseHasBeenClosed()
    {
        $archive = sys_get_temp_dir() . '/dwtartest' . md5(time()) . '.tar';

        $tar = new Tar();
        $tar->create($archive);
        $tar->close();

        $tar->close();
        $this->assertTrue(true); // succeed if no exception, yet
    }

    /**
     * @depends testExtBz2IsInstalled
     */
    public function testGetArchiveWithBzipCompress()
    {
        $dir = $this->getDir() . '/tar';
        $tar = new Tar();
        $tar->setCompression(9, Tar::COMPRESS_BZIP);
        $tar->create();
        $tar->addFile("$dir/zero.txt", 'zero.txt');
        $file = $tar->getArchive();

        $this->assertIsString($file); // 1 header block + 2 footer blocks
    }

    public function testSaveWithCompressionAuto()
    {
        $dir = $this->getDir() . '/tar';
        $tar = new Tar();
        $tar->setCompression(-1);
        $tar->create();
        $tar->addFile("$dir/zero.txt", 'zero.txt');

        $tar->save(vfsStream::url('home_root_path/archive_file'));
        $this->assertTrue(true); // succeed if no exception, yet
    }

    public function testSaveWithInvalidDestinationFile()
    {
        $this->expectException(ArchiveIOException::class);
        $dir = $this->getDir() . '/tar';
        $tar = new Tar();
        $tar->setCompression();
        $tar->create();
        $tar->addFile("$dir/zero.txt", 'zero.txt');

        $tar->save(vfsStream::url('archive_file'));
        $this->assertTrue(true); // succeed if no exception, yet
    }

    public function testNumberEncodeDecode()
    {
        // 2^34 + 17 = 2^2 * 2^32 + 17
        $refValue = (1 << 34) + 17;
        $encoded = Tar::numberEncode($refValue, 12);
        $this->assertEquals(pack('CCnNN', 128, 0, 0, 1 << 2, 17), $encoded);
        $decoded = Tar::numberDecode($encoded);
        $this->assertEquals($refValue, $decoded);

        $encoded = Tar::numberEncode($refValue, 7);
        $this->assertEquals(pack('CnN', 128, 1 << 2, 17), $encoded);
        $decoded = Tar::numberDecode($encoded);
        $this->assertEquals($refValue, $decoded);

        $refValue = -1234;
        $encoded = Tar::numberEncode($refValue, 12);
        $this->assertEquals(pack('CCnNN', 0xFF, 0xFF, 0xFFFF, 0xFFFFFFFF, -1234), $encoded);
        $decoded = Tar::numberDecode($encoded);
        $this->assertEquals($refValue, $decoded);

        $encoded = Tar::numberEncode($refValue, 3);
        $this->assertEquals(pack('Cn', 0xFF, -1234), $encoded);
        $decoded = Tar::numberDecode($encoded);
        $this->assertEquals($refValue, $decoded);
    }

    public function testReadCurrentEntry()
    {
        $tar = new Tar();
        $tar->open(__DIR__ . '/tar/test.tar');
        $out = sys_get_temp_dir() . '/dwtartest' . md5(time());
        $tar->extract($out);

        $tar = new Tar();
        $tar->open(__DIR__ . '/tar/test.tar');
        $pathsRead = array();
        foreach ($tar->yieldContents() as $i) {
            $this->assertFileExists($out . '/' . $i->getPath());
            if ($i->getIsdir()) {
                $this->assertEquals('', $tar->readCurrentEntry());
            } else {
                $this->assertStringEqualsFile($out . '/' . $i->getPath(), $tar->readCurrentEntry());
            }
            $pathsRead[] = $i->getPath();
        }
        $pathsReadRef = array('tar', 'tar/testdata1.txt', 'tar/foobar', 'tar/foobar/testdata2.txt');
        $this->assertEquals($pathsReadRef, $pathsRead);

        self::RDelete($out);
    }

    /**
     * Create an archive, extract it, and compare file properties
     */
    public function testFilePropertiesPreservation()
    {
        $input = glob($this->getDir() . '/../src/*');
        $archive = sys_get_temp_dir() . '/dwtartest' . md5(time()) . '.tar';
        $extract = sys_get_temp_dir() . '/dwtartest' . md5(time() + 1);

        // Create archive
        $tar = new Tar();
        $tar->create($archive);
        foreach ($input as $path) {
            $file = basename($path);
            $tar->addFile($path, $file);
        }
        $tar->close();
        $this->assertFileExists($archive);

        // Extract archive
        $tar = new Tar();
        $tar->open($archive);
        $tar->extract($extract);
        $tar->close();

        // Compare file properties
        foreach ($input as $originalPath) {
            $filename = basename($originalPath);
            $extractedPath = $extract . '/' . $filename;

            $this->assertFileExists($extractedPath, "Extracted file should exist: $filename");

            // Compare file sizes
            $originalSize = filesize($originalPath);
            $extractedSize = filesize($extractedPath);
            $this->assertEquals($originalSize, $extractedSize, "File size should match for: $filename");

            // Compare file contents
            $originalContent = file_get_contents($originalPath);
            $extractedContent = file_get_contents($extractedPath);
            $this->assertEquals($originalContent, $extractedContent, "File content should match for: $filename");

            // Compare modification times (allow small difference due to tar format limitations)
            $originalMtime = filemtime($originalPath);
            $extractedMtime = filemtime($extractedPath);
            $this->assertLessThanOrEqual(1, abs($originalMtime - $extractedMtime),
                "Modification time should be preserved (within 1 second) for: $filename");

            // Compare file permissions (only on Unix-like systems)
            if (DIRECTORY_SEPARATOR === '/') {
                $originalPerms = fileperms($originalPath) & 0777;
                $extractedPerms = fileperms($extractedPath) & 0777;
                $this->assertEquals($originalPerms, $extractedPerms,
                    "File permissions should match for: $filename");
            }
        }

        self::RDelete($extract);
        unlink($archive);
    }

    /**
     * An entry with less data than its declared size must be rejected and its partial file removed.
     */
    public function testTruncatedEntryExtract()
    {
        $dir = $this->getDir() . '/tar';
        $out = sys_get_temp_dir() . '/phpa-truncated-out-' . md5(uniqid('', true));

        $tar = new Tar();
        $tar->open("$dir/truncated.tar");
        try {
            $tar->extract($out);
            $this->fail('Extracting a truncated entry did not fail');
        } catch (ArchiveCorruptedException $e) {
            $this->assertFileNotExists("$out/truncated.txt");
        } finally {
            self::RDelete($out);
        }
    }

    /**
     * A failed extraction must close the archive
     */
    public function testExtractClosesArchiveOnException()
    {
        $dir = $this->getDir() . '/tar';
        $out = sys_get_temp_dir() . '/phpa-truncated-out-' . md5(uniqid('', true));

        $tar = new Tar();
        $tar->open("$dir/truncated.tar");
        try {
            $tar->extract($out);
        } catch (ArchiveCorruptedException $e) {
            $this->expectException(ArchiveIOException::class);
            $this->expectExceptionMessage('Can not read from a closed archive');
            $tar->extract($out);
        } finally {
            self::RDelete($out);
        }
    }

    /**
     * Skipping an excluded entry with less data than its declared size must stop at the end of the archive.
     */
    public function testTruncatedEntrySkip()
    {
        $dir = $this->getDir() . '/tar';
        $data = file_get_contents("$dir/truncated.tar");
        $archives = array('tar' => $data);
        if (extension_loaded('zlib')) {
            $archives['tgz'] = gzencode($data);
        }
        if (extension_loaded('bz2')) {
            $archives['tbz'] = bzcompress($data);
        }

        foreach ($archives as $ext => $content) {
            $tmp = sys_get_temp_dir() . '/phpa-truncated-' . md5(uniqid('', true)) . '.' . $ext;
            $out = sys_get_temp_dir() . '/phpa-truncated-out-' . md5(uniqid('', true));
            file_put_contents($tmp, $content);

            $tar = new Tar();
            $tar->open($tmp);
            try {
                $this->assertEquals(array(), $tar->extract($out, '', '/truncated/'), $ext);
            } finally {
                self::RDelete($out);
                unlink($tmp);
            }
        }
    }

    /**
     * Create a tar archive with three files of ten bytes each
     *
     * @param string $file the path to save the archive to
     */
    protected function createLimitArchive($file)
    {
        $tar = new Tar();
        $tar->create($file);
        $tar->addData('one.txt', str_repeat('1', 10));
        $tar->addData('two.txt', str_repeat('2', 10));
        $tar->addData('three.txt', str_repeat('3', 10));
        $tar->close();
    }

    /**
     * Extraction must stop when reading the archive exceeds the size limit
     */
    public function testExtractionSizeLimit()
    {
        foreach ($this->extensions as $ext) {
            $tmp = sys_get_temp_dir() . '/phpa-limit-' . md5(uniqid('', true)) . '.' . $ext;
            $out = sys_get_temp_dir() . '/phpa-limit-out-' . md5(uniqid('', true));
            $this->createLimitArchive($tmp);

            // three header and data blocks plus two end blocks
            $tar = new Tar();
            $tar->setExtractionSizeLimit(4096);
            $tar->open($tmp);
            $this->assertCount(3, $tar->extract($out), $ext);
            self::RDelete($out);

            // ends after the header of the third file
            $tar = new Tar();
            $tar->setExtractionSizeLimit(2560);
            $tar->open($tmp);
            try {
                $tar->extract($out);
                $this->fail("Size limit was not enforced for $ext");
            } catch (ArchiveLimitException $e) {
                $this->assertFileExists("$out/two.txt", $ext);
                $this->assertFileNotExists("$out/three.txt", $ext);
            } finally {
                self::RDelete($out);
                unlink($tmp);
            }
        }
    }

    /**
     * Provide archive data that is read but never extracted
     *
     * @return array[] the uncompressed archive data and the exclude expression
     */
    public function provideUnextractedData()
    {
        $dir = $this->getDir() . '/tar';
        return array(
            'skipped entry' => array(file_get_contents("$dir/truncated.tar"), '/truncated/'),
            'zero blocks' => array(str_repeat("\0", 1048576), ''),
        );
    }

    /**
     * Data that is read but never extracted must count toward the size limit
     *
     * @dataProvider provideUnextractedData
     * @param string $data the uncompressed archive data
     * @param string $exclude a regular expression of files to exclude
     */
    public function testExtractionSizeLimitCountsUnextractedData($data, $exclude)
    {
        $archives = array('tar' => $data);
        if (extension_loaded('zlib')) {
            $archives['tgz'] = gzencode($data);
        }
        if (extension_loaded('bz2')) {
            $archives['tbz'] = bzcompress($data);
        }

        foreach ($archives as $ext => $content) {
            $tmp = sys_get_temp_dir() . '/phpa-unextracted-' . md5(uniqid('', true)) . '.' . $ext;
            $out = sys_get_temp_dir() . '/phpa-unextracted-out-' . md5(uniqid('', true));
            file_put_contents($tmp, $content);

            $tar = new Tar();
            $tar->setExtractionSizeLimit(65536);
            $tar->open($tmp);
            try {
                $tar->extract($out, '', $exclude);
                $this->fail("Size limit was not enforced for $ext");
            } catch (ArchiveLimitException $e) {
                $this->assertStringContainsString('Reading the archive exceeds', $e->getMessage(), $ext);
            } finally {
                self::RDelete($out);
                unlink($tmp);
            }
        }
    }

    /**
     * Extraction must stop before the entry that exceeds the file limit, skipped entries do not count
     */
    public function testExtractionFileLimit()
    {
        foreach ($this->extensions as $ext) {
            $tmp = sys_get_temp_dir() . '/phpa-limit-' . md5(uniqid('', true)) . '.' . $ext;
            $out = sys_get_temp_dir() . '/phpa-limit-out-' . md5(uniqid('', true));
            $this->createLimitArchive($tmp);

            $tar = new Tar();
            $tar->setExtractionFileLimit(2);
            $tar->open($tmp);
            $this->assertCount(2, $tar->extract($out, '', '/one/'), $ext);
            self::RDelete($out);

            $tar = new Tar();
            $tar->setExtractionFileLimit(2);
            $tar->open($tmp);
            try {
                $tar->extract($out);
                $this->fail("File limit was not enforced for $ext");
            } catch (ArchiveLimitException $e) {
                $this->assertFileExists("$out/two.txt", $ext);
                $this->assertFileNotExists("$out/three.txt", $ext);
            } finally {
                self::RDelete($out);
                unlink($tmp);
            }
        }
    }

    /**
     * A failed write must abort the extraction and remove the partial file
     */
    public function testExtractToFullDisk()
    {
        $tmp = sys_get_temp_dir() . '/phpa-full-' . md5(uniqid('', true)) . '.tar';
        $out = vfsStream::url('home_root_path/out');
        $this->createLimitArchive($tmp);
        vfsStream::setQuota(15);

        $tar = new Tar();
        $tar->open($tmp);
        try {
            $tar->extract($out);
            $this->fail('Extracting to a full disk did not fail');
        } catch (ArchiveIOException $e) {
            $this->assertStringEqualsFile("$out/one.txt", str_repeat('1', 10));
            $this->assertFileNotExists("$out/two.txt");
        } finally {
            unlink($tmp);
        }
    }

    /**
     * recursive rmdir()/unlink()
     *
     * @static
     * @param $target string
     */
    public static function RDelete($target)
    {
        if (!is_dir($target)) {
            unlink($target);
        } else {
            $dh = dir($target);
            while (false !== ($entry = $dh->read())) {
                if ($entry == '.' || $entry == '..') {
                    continue;
                }
                self::RDelete("$target/$entry");
            }
            $dh->close();
            rmdir($target);
        }
    }
}
