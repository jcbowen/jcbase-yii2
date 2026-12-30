<?php

namespace Jcbowen\JcbaseYii2\Tests;

use Exception;
use InvalidArgumentException;
use Jcbowen\JcbaseYii2\components\IdCipher;
use Jcbowen\JcbaseYii2\components\SM4;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * IdCipher 单元测试
 *
 * 基准值来源：jcbaseGo IDCipher::EncryptUint64 实算（SM4-CBC + Std Base64 + URL-safe 替换、保留 = 填充），
 * PHP 侧 IdCipher / SM4 组件双向验证一致。
 */
class IdCipherTest extends TestCase
{
    /**
     * @var array jcbaseGo 侧实算的固定基准值：ID => 密文
     */
    const GO_FIXTURES = [
        1           => 'bww7PdMXlWaFidU7SmsKOA==',
        2           => 'b1tvoDtxXUQK2dilKR3DqQ==',
        10          => '7Punwsi0lyQg1_YiEuDfqA==',
        193         => 'cSHlPi3w4JXdWHfLTfTD9w==',
        999         => 'WlfaYD_O7PEAjnIIVMlfbA==',
        4294967295  => '5WdvqTpI2WmMUtTkDJ-Z2Q==',
    ];

    /**
     * 用例执行后恢复 SM4 的驱动开关，避免影响同进程内的其他用例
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
     * 加密结果与 jcbaseGo 基准值逐字节一致（OpenSSL 驱动）
     */
    public function testEncryptMatchesGoFixtures(): void
    {
        $cipher = new IdCipher();

        foreach (self::GO_FIXTURES as $id => $expected) {
            $this->assertSame($expected, $cipher->encrypt($id), "ID {$id} 的密文与 jcbaseGo 基准值不一致");
        }
    }

    /**
     * 输出为 URL-safe Base64 且保留 = 填充（适合放进 URL / 二维码，不含 +、/ 等需转义的字符）
     */
    public function testEncryptOutputIsUrlSafe(): void
    {
        $cipher = new IdCipher();

        foreach (self::GO_FIXTURES as $id => $expected) {
            // 用 assertSame + preg_match 而非 assertMatchesRegularExpression，兼容 phpunit 8.5
            $this->assertSame(1, preg_match('/^[A-Za-z0-9_-]+={0,2}$/', $cipher->encrypt($id)));
        }

        // 最长场景：PHP_INT_MAX 加密后 44 字符，远小于常见的 64 字符长度校验上限
        $this->assertLessThanOrEqual(64, strlen($cipher->encrypt(PHP_INT_MAX)));
    }

    /**
     * 加密后解密可还原（含边界值 0 与 PHP_INT_MAX）
     */
    public function testRoundTrip(): void
    {
        $cipher = new IdCipher();

        $ids = [0, 1, 2, 193, 999, 4294967295, PHP_INT_MAX, random_int(1000000, 999999999)];
        foreach ($ids as $id) {
            $this->assertSame($id, $cipher->decrypt($cipher->encrypt($id)), "ID {$id} 往返不一致");
        }

        $this->assertSame(0, $cipher->decrypt($cipher->encrypt(0)));
        $this->assertSame(PHP_INT_MAX, $cipher->decrypt($cipher->encrypt(PHP_INT_MAX)));
    }

    /**
     * 解密兼容标准 Base64 形式的输入（把 - → +、_ → / 后仍可解密，兼容旧密文）
     */
    public function testDecryptAcceptsStdBase64(): void
    {
        $cipher = new IdCipher();

        foreach (self::GO_FIXTURES as $id => $expected) {
            $std = str_replace(['-', '_'], ['+', '/'], $expected);
            $this->assertSame($id, $cipher->decrypt($std), "ID {$id} 的标准 Base64 密文应可解密");
        }
    }

    /**
     * 解密兼容丢失 = 填充、以及被空白分隔的密文（URL 参数、二维码扫描等场景）
     */
    public function testDecryptAcceptsLenientInput(): void
    {
        $cipher = new IdCipher();

        $noPad = rtrim($cipher->encrypt(999), '=');
        $this->assertSame(999, $cipher->decrypt($noPad), '丢失填充的密文应可解密');

        $withNewlines = chunk_split($cipher->encrypt(12345), 8, "\n");
        $this->assertSame(12345, $cipher->decrypt($withNewlines), '带换行的密文应可解密');
    }

    /**
     * 非法密文必须抛 RuntimeException（而不是静默返回错误结果）
     */
    public function testDecryptRejectsInvalidCipher(): void
    {
        $cipher = new IdCipher();

        // 混入非法字符
        $this->expectException(RuntimeException::class);
        $cipher->decrypt('a-b_c%');
    }

    /**
     * 解密出的明文不是纯数字时必须抛异常（密钥或算法口径不一致的场景）
     */
    public function testDecryptRejectsNonNumericPlain(): void
    {
        // 用同一个默认密钥把非数字字符串加密，再交给 IdCipher 解密
        $cipherText = (new SM4([
            'text'     => 'abc',
            'mode'     => 'CBC',
            'encoding' => SM4::ENCODING_BASE64_URL_PAD,
        ]))->encrypt();

        $this->expectException(RuntimeException::class);
        (new IdCipher())->decrypt($cipherText);
    }

    /**
     * 明文超出 PHP_INT_MAX 时必须抛异常，不能静默截断
     */
    public function testDecryptRejectsOverflow(): void
    {
        // PHP_INT_MAX + 1 = 2^63。不能让 PHP 参与运算（int 溢出会退化成 float，转字符串后是科学计数法），
        // 必须直接写字面量十进制字符串
        $overflow = '9223372036854775808';

        $cipherText = (new SM4([
            'text'     => $overflow,
            'mode'     => 'CBC',
            'encoding' => SM4::ENCODING_BASE64_URL_PAD,
        ]))->encrypt();

        $this->expectException(RuntimeException::class);
        (new IdCipher())->decrypt($cipherText);
    }

    /**
     * decryptNonZero：正常 ID 可解出；0 必须抛异常（业务实体 ID 恒为正）
     */
    public function testDecryptNonZero(): void
    {
        $cipher = new IdCipher();

        $this->assertSame(123, $cipher->decryptNonZero($cipher->encrypt(123)));

        $this->expectException(RuntimeException::class);
        $cipher->decryptNonZero($cipher->encrypt(0));
    }

    /**
     * 负数 ID 必须抛 InvalidArgumentException（Go 侧对应uint64 无负值语义）
     */
    public function testEncryptRejectsNegative(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new IdCipher())->encrypt(-1);
    }

    /**
     * 密钥不匹配的密文必须抛异常，而不是解出一串错误结果
     */
    public function testDecryptRejectsWrongKey(): void
    {
        $encrypted = (new IdCipher([
            'key' => '0123456789abcdef',
            'iv'  => 'fedcba9876543210',
        ]))->encrypt(7);

        $this->expectException(RuntimeException::class);
        (new IdCipher())->decrypt($encrypted);
    }

    /**
     * 非法构造参数（密钥长度错误）必须抛 RuntimeException
     */
    public function testRejectsInvalidKeyLength(): void
    {
        $this->expectException(RuntimeException::class);
        (new IdCipher(['key' => 'short']))->encrypt(1);
    }

    /**
     * 构造参数优先级高于 Yii params，params 优先于默认值；
     * params 只配一项时另一项回落到默认值
     */
    public function testConfigPriority(): void
    {
        $default   = new IdCipher();
        $customKey = 'abcdefgh12345678';
        $customIv  = '87654321hgfedcba';

        // 模拟 Yii 应用，校验密钥来源优先级
        $app = $this->bootYiiApp(['idCipher' => ['key' => $customKey, 'iv' => $customIv]]);

        try {
            $fromParams = new IdCipher();
            $this->assertSame($fromParams->encrypt(100), $this->encryptWith($customKey, $customIv, 100), '未传构造参数时应使用 params 配置');
            $this->assertNotSame($default->encrypt(100), $fromParams->encrypt(100), 'params 配置应覆盖默认值');
            $this->assertSame(100, $fromParams->decrypt($fromParams->encrypt(100)));

            // 构造参数优先级最高
            $fromCtor = new IdCipher(['key' => '0123456789abcdef', 'iv' => 'fedcba9876543210']);
            $this->assertNotSame($fromParams->encrypt(100), $fromCtor->encrypt(100), '构造参数应优先于 params');
            $this->assertSame($fromCtor->encrypt(100), $this->encryptWith('0123456789abcdef', 'fedcba9876543210', 100));

            // params 只配 iv 时，key 回落到默认值
            $app->params = ['idCipher' => ['iv' => $customIv]];
            $partial     = new IdCipher();
            $this->assertSame($partial->encrypt(5), $this->encryptWith('jcbase.sm4_key__', $customIv, 5));
        } finally {
            \Yii::$app = null;
        }
    }

    /**
     * 构造参数 key / iv 传入非字符串（如数组）必须抛异常，而不是静默强转成错误密钥
     */
    public function testRejectsNonStringConstructorConfig(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new IdCipher(['key' => ['bad']]);
    }

    /**
     * params 中 key / iv 配置存在但类型错误（int / 数组）必须抛异常；
     * 静默回落到随源码分发的默认密钥会掩盖误配置
     */
    public function testRejectsNonStringParamsConfig(): void
    {
        $this->bootYiiApp(['idCipher' => ['key' => 12345, 'iv' => ['bad']]]);

        try {
            $this->expectException(InvalidArgumentException::class);
            new IdCipher();
        } finally {
            \Yii::$app = null;
        }
    }

    /**
     * params 中值为 null 的占位写法视为「未配置」，回落默认值，加密结果与默认密钥基准值一致
     */
    public function testNullParamsValueFallsBackToDefault(): void
    {
        $this->bootYiiApp(['idCipher' => ['key' => null, 'iv' => null]]);

        try {
            $this->assertSame(self::GO_FIXTURES[193], (new IdCipher())->encrypt(193));
        } finally {
            \Yii::$app = null;
        }
    }

    /**
     * 构造 Yii 应用桩并挂到 \Yii::$app 上，供 params 相关用例使用
     *
     * @param array $params 应用参数
     *
     * @return IdCipherTestAppStub
     */
    private function bootYiiApp(array $params): IdCipherTestAppStub
    {
        // 部分 vendor 构建不会通过 files autoload 注册 Yii 类，存在类文件时显式引入；
        // 注意要检查根命名空间 Yii（与 IdCipher::param() 的判断一致），不能查 yii\base\Component——
        // 应用桩 extends \yii\base\Component 会在文件加载时触发 Component 的 autoload，造成误判
        if (!class_exists('Yii', false)) {
            $yiiFile = __DIR__ . '/../vendor/yiisoft/yii2/Yii.php';
            if (!file_exists($yiiFile)) {
                $this->markTestSkipped('yiisoft/yii2 未安装，跳过 params 相关用例');
            }
            require_once $yiiFile;
        }

        $app         = new IdCipherTestAppStub();
        $app->params = $params;
        \Yii::$app   = $app;

        return $app;
    }

    /**
     * 强制纯 PHP 驱动（CentOS 7 无 OpenSSL SM4 的降级路径）时，结果仍与基准值一致
     */
    public function testPurePhpDriverMatchesFixtures(): void
    {
        SM4::$forcePurePhp = true;

        try {
            $cipher = new IdCipher();

            foreach (self::GO_FIXTURES as $id => $expected) {
                $this->assertSame($expected, $cipher->encrypt($id), "纯 PHP 驱动下 ID {$id} 的密文与基准值不一致");
                $this->assertSame($id, $cipher->decrypt($expected), "纯 PHP 驱动下密文 {$expected} 应解出 {$id}");
            }
        } finally {
            SM4::$forcePurePhp = false;
        }
    }

    /**
     * 用指定密钥直接走 SM4 加密（用于校验 IdCipher 的密钥来源优先级）
     *
     * @param string $key
     * @param string $iv
     * @param int    $id
     *
     * @return string
     * @throws Exception
     */
    private function encryptWith(string $key, string $iv, int $id): string
    {
        return (new SM4([
            'text'     => (string)$id,
            'key'      => $key,
            'iv'       => $iv,
            'mode'     => 'CBC',
            'encoding' => SM4::ENCODING_BASE64_URL_PAD,
        ]))->encrypt();
    }
}

/**
 * 测试用 Yii 应用桩：仅提供 params 属性，模拟 Yii::$app->params 的读取
 */
class IdCipherTestAppStub extends \yii\base\Component
{
    /**
     * @var array 应用参数
     */
    public $params = [];
}
