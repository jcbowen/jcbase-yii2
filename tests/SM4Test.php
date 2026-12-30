<?php

namespace Jcbowen\JcbaseYii2\Tests;

use Exception;
use Jcbowen\JcbaseYii2\components\SM4;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * SM4 组件单元测试
 *
 * 覆盖：国标测试向量、OpenSSL 与纯 PHP 双驱动一致性、编码矩阵往返、别名等价、错误路径。
 */
class SM4Test extends TestCase
{
    /**
     * 用例执行后恢复 SM4 的驱动开关与默认状态
     */
    protected function setUp(): void
    {
        SM4::$forcePurePhp = false;
    }

    protected function tearDown(): void
    {
        SM4::$forcePurePhp = false;
    }

    /**
     * 国标测试向量（GM/T 0002-2012 附录 A.1）：
     * key = 明文 = 0123456789abcdeffedcba9876543210，密文 = 681edf34d206965e86b3e94f536e4246
     */
    public function testStandardVectorEcb(): void
    {
        $key = hex2bin('0123456789abcdeffedcba9876543210');

        foreach ([false, true] as $pure) {
            SM4::$forcePurePhp = $pure;

            $cipherText = (new SM4([
                'text'     => $key,
                'key'      => $key,
                'mode'     => 'ECB',
                'encoding' => SM4::ENCODING_HEX,
            ]))->encrypt();

            // PKCS7 会补一整个填充块（16 字节），标准向量只对应第一个分组
            $this->assertSame(
                '681edf34d206965e86b3e94f536e4246',
                substr($cipherText, 0, 32),
                ($pure ? '纯 PHP 驱动' : '默认驱动') . ' 的国标测试向量不通过'
            );
        }
    }

    /**
     * 两种驱动（OpenSSL / 纯 PHP）的加解密结果逐字节一致，同一份密文可互解
     */
    public function testDriversProduceIdenticalCiphertext(): void
    {
        $text = 'SM4 双驱动一致性测试：中文 mixed 123 !@#';

        foreach (['CBC', 'ECB'] as $mode) {
            // 注意：这里不能把 text 放进基础配置再用数组 + 合并——并集会保留左侧已有的键
            $config = [
                'mode' => $mode,
                'key'  => 'jcbase.sm4_key__',
            ];
            if ($mode === 'CBC') {
                $config['iv'] = 'jcbase.sm4_iv___';
            }

            $openssl = (new SM4($config + ['text' => $text]))->encrypt();

            SM4::$forcePurePhp = true;
            $pure = (new SM4($config + ['text' => $text]))->encrypt();
            SM4::$forcePurePhp = false;

            $this->assertSame($openssl, $pure, "模式 {$mode} 两种驱动的密文不一致");

            // 密文互解：OpenSSL 加密 -> 纯 PHP 解密，反向同样
            SM4::$forcePurePhp = true;
            $this->assertSame($text, (new SM4($config + ['text' => $openssl]))->decrypt());
            SM4::$forcePurePhp = false;
            $this->assertSame($text, (new SM4($config + ['text' => $pure]))->decrypt());
        }
    }

    /**
     * 数据源：全部编码格式（含旧名称别名）
     *
     * @return array
     */
    public function encodingProvider(): array
    {
        return [
            'Std（旧名）'          => ['Std'],
            'Base64'              => ['Base64'],
            'Raw（旧名）'          => ['Raw'],
            'Base64NoPad'         => ['Base64NoPad'],
            'RawURL（旧名）'       => ['RawURL'],
            'Base64URL'           => ['Base64URL'],
            'Base64URLPad'        => ['Base64URLPad'],
            'Hex'                 => ['Hex'],
        ];
    }

    /**
     * 每种编码加解密往返均可还原
     *
     * @dataProvider encodingProvider
     */
    public function testEncodingRoundTrip(string $encoding): void
    {
        $text = '编码往返测试 abc 123 中文 emoji 😉';

        foreach ([false, true] as $pure) {
            SM4::$forcePurePhp = $pure;

            $cipherText = (new SM4(['text' => $text, 'encoding' => $encoding]))->encrypt();
            $this->assertSame(
                $text,
                (new SM4(['text' => $cipherText, 'encoding' => $encoding]))->decrypt(),
                "编码 {$encoding} 往返失败（" . ($pure ? '纯 PHP' : '默认驱动') . '）'
            );
        }
    }

    /**
     * 新旧编码名行为完全一致（别名语义）
     */
    public function testEncodingAliasesAreEquivalent(): void
    {
        $text = '别名等价性测试';

        $pairs = [
            ['Std', 'Base64'],
            ['Raw', 'Base64NoPad'],
            ['RawURL', 'Base64URL'],
        ];

        foreach ($pairs as list($old, $new)) {
            $oldOut = (new SM4(['text' => $text, 'encoding' => $old]))->encrypt();
            $newOut = (new SM4(['text' => $text, 'encoding' => $new]))->encrypt();
            $this->assertSame($oldOut, $newOut, "编码 {$old} 与 {$new} 输出不一致");

            $this->assertSame(
                $text,
                (new SM4(['text' => $oldOut, 'encoding' => $new]))->decrypt(),
                "新名 {$new} 应能解密旧名 {$old} 的密文"
            );
        }
    }

    /**
     * Base64URLPad = Std 输出做 URL-safe 替换（保留 =），即 Go base64.URLEncoding 的口径
     */
    public function testBase64UrlPadMatchesGoUrleEncoding(): void
    {
        $text = 'abcdefghijklmnopqrstuvwxyz0123456789';

        $std   = (new SM4(['text' => $text, 'encoding' => 'Std']))->encrypt();
        $urlPad = (new SM4(['text' => $text, 'encoding' => SM4::ENCODING_BASE64_URL_PAD]))->encrypt();

        $this->assertSame(str_replace(['+', '/'], ['-', '_'], $std), $urlPad);
        $this->assertSame(1, preg_match('/^[A-Za-z0-9_-]+={0,2}$/', $urlPad));
    }

    /**
     * 未知编码名必须抛异常（修复前会静默按 Std 处理）
     */
    public function testUnknownEncodingThrows(): void
    {
        $this->expectException(Exception::class);
        (new SM4(['text' => 'x', 'encoding' => 'Oops']))->encrypt();
    }

    /**
     * 密钥 / IV 长度非法必须抛异常
     */
    public function testInvalidKeyAndIvLengthThrows(): void
    {
        try {
            (new SM4(['text' => 'x', 'key' => 'short']))->encrypt();
            $this->fail('密钥长度非法时应抛出异常');
        } catch (Exception $e) {
            $this->assertStringContainsString('密钥长度', $e->getMessage());
        }

        try {
            (new SM4(['text' => 'x', 'iv' => 'short-iv']))->encrypt();
            $this->fail('IV 长度非法时应抛出异常');
        } catch (Exception $e) {
            $this->assertStringContainsString('向量长度', $e->getMessage());
        }
    }

    /**
     * 混入非法字符的 Base64 密文必须抛明确异常（严格解码；修复前会被静默丢弃后报"长度非法"）
     */
    public function testInvalidBase64Throws(): void
    {
        try {
            (new SM4(['text' => 'a-b_c%', 'encoding' => 'Std']))->decrypt();
            $this->fail('非法 Base64 字符应抛出异常');
        } catch (Exception $e) {
            $this->assertStringContainsString('Base64', $e->getMessage());
        }
    }

    /**
     * 非法十六进制密文必须抛明确异常
     */
    public function testInvalidHexThrows(): void
    {
        try {
            (new SM4(['text' => 'zz@@!!', 'encoding' => 'Hex']))->decrypt();
            $this->fail('非法十六进制应抛出异常');
        } catch (Exception $e) {
            $this->assertStringContainsString('十六进制', $e->getMessage());
        }
    }

    /**
     * 密文中的空白（换行 / 空格）应被忽略，兼容 PEM 风格换行与复制粘贴场景
     */
    public function testWhitespaceInCipherIsIgnored(): void
    {
        $text      = '空白容错测试 123';
        $cipherText = (new SM4(['text' => $text]))->encrypt();

        $this->assertSame($text, (new SM4(['text' => chunk_split($cipherText, 8, "\n")]))->decrypt());
        $this->assertSame($text, (new SM4(['text' => '  ' . $cipherText . ' ']))->decrypt());
    }

    /**
     * Hex 编码的密文同样应忽略空白，与 Base64 分支口径一致；
     * 含 PEM 风格换行、中间空格的 Hex 密文仍可正常解密
     */
    public function testWhitespaceInHexCipherIsIgnored(): void
    {
        $text      = '空白容错测试 123';
        $cipherHex = (new SM4(['text' => $text, 'encoding' => 'Hex']))->encrypt();

        $this->assertSame($text, (new SM4(['text' => chunk_split($cipherHex, 8, "\n"), 'encoding' => 'Hex']))->decrypt());
        $this->assertSame($text, (new SM4(['text' => '  ' . $cipherHex . ' ', 'encoding' => 'Hex']))->decrypt());
        $this->assertSame($text, (new SM4(['text' => implode(' ', str_split($cipherHex, 16)), 'encoding' => 'Hex']))->decrypt());
    }

    /**
     * 密文被篡改后解密应在去填充阶段失败（PKCS7 校验），不能返回静默的错误明文
     */
    public function testCorruptedCipherThrowsOnUnpad(): void
    {
        $cipherText = (new SM4(['text' => 'tamper test 123']))->encrypt();

        // 篡改密文中间字节
        $bytes = base64_decode($cipherText);
        $bytes[8] = $bytes[8] ^ "\x01";
        $tampered = base64_encode($bytes);

        $this->expectException(Exception::class);
        (new SM4(['text' => $tampered]))->decrypt();
    }

    /**
     * 环境自检应通过（国标向量 + 双路径往返）
     */
    public function testSelfTestPasses(): void
    {
        $report = SM4::selfTest();

        $this->assertTrue($report['vector']);
        $this->assertTrue($report['currentDriver']);
        $this->assertTrue($report['purePhp']);
        $this->assertContains($report['driver'], ['openssl', 'pure-php']);
    }
}
