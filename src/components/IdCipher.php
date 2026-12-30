<?php

namespace Jcbowen\JcbaseYii2\components;

use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Class IdCipher
 *
 * 对外 ID 加密组件：把业务实体的自增 ID 加密为适合放进 URL / 二维码的短密文。
 * 与 Go 共享库 jcbaseGo 的 IDCipher（component/security/id.go）逐字节互通：
 *   SM4-CBC + PKCS7 + 标准 Base64，再做 +→-、/→_ 的 URL-safe 替换，保留 = 填充。
 *   即 SM4::ENCODING_BASE64_URL_PAD 编码，等价于 Go 的 base64.URLEncoding。
 *
 * 与包内已有 Util::encryptId()（AES 版）的区别：
 *   - 算法不同：本类走 SM4（与 Go 端互解），Util::encryptId() 走 AES-256-CBC（仅 PHP 端使用）；
 *   - 输出口径不同：本类保留 = 填充，Util::encryptId() 会去掉 =。两者不可混用。
 *
 * 与 Go 侧的有意差异：
 *   Go 的 util.EncryptID 在加解密失败时会降级返回原始 ID 字符串（宽松处理）；
 *   本类作为依赖库，失败一律抛异常，是否降级由调用方自行决定。
 *
 * 密钥来源（优先级从高到低）：
 *   1. 构造参数 key / iv；
 *   2. Yii 配置 Yii::$app->params['idCipher']['key' / 'iv']（未安装 Yii 或未配置时跳过）；
 *   3. SM4 组件默认值（jcbase.sm4_key__ / jcbase.sm4_iv___，与 jcbaseGo 一致）。
 *
 * 安全边界（重要）：
 *   默认密钥随源码分发、人尽皆知，且 CBC 模式使用固定 IV，同一 ID 加密结果恒定。
 *   本组件解决的是「不暴露自增 ID、防止遍历」，不提供机密性保证；
 *   需要真正保密时，必须由项目自行覆盖 key / iv（并保持 Go 侧同步覆盖，否则两边无法互解）。
 *
 * 使用示例：
 *   use Jcbowen\JcbaseYii2\components\IdCipher;
 *
 *   $cipher = (new IdCipher())->encrypt(193);      // cSHlPi3w4JXdWHfLTfTD9w==
 *   $id     = (new IdCipher())->decrypt($cipher);  // 193
 *
 *   // 拼进 URL、二维码等对外暴露的内容
 *   $qr = 'https://example.com/detail?id=' . (new IdCipher())->encrypt($id);
 *
 *   // 覆盖密钥（构造参数优先于 params，params 优先于默认值）
 *   $c = new IdCipher(['key' => '0123456789abcdef', 'iv' => 'fedcba9876543210']);
 *
 * @author Bowen
 * @email bowen@jiuchet.com
 * @package Jcbowen\JcbaseYii2\components
 */
class IdCipher
{
    /**
     * Yii params 中本组件配置的下标名：params['idCipher']['key' / 'iv']
     */
    const PARAMS_KEY = 'idCipher';

    /**
     * @var string 加密密钥，16 字节；空字符串表示使用 params 或 SM4 默认值
     */
    public $key = '';

    /**
     * @var string 初始化向量，16 字节；空字符串表示使用 params 或 SM4 默认值
     */
    public $iv = '';

    /**
     * 构造函数
     *
     * @param array $config 可选配置：key、iv。构造参数优先级最高，其次读 Yii params，最后用 SM4 默认值
     *
     * @throws InvalidArgumentException key / iv 配置存在但类型不是字符串时抛出
     */
    public function __construct(array $config = [])
    {
        foreach ($config as $name => $value) {
            if (property_exists($this, $name)) {
                if ($value !== null && !is_string($value)) {
                    throw new InvalidArgumentException("构造参数 \$config['{$name}'] 类型错误，必须为字符串，当前为 " . gettype($value));
                }
                $this->$name = $value;
            }
        }

        if ((string)$this->key === '') {
            $paramKey = self::param('key');
            if ($paramKey !== '') {
                $this->key = $paramKey;
            }
        }
        if ((string)$this->iv === '') {
            $paramIv = self::param('iv');
            if ($paramIv !== '') {
                $this->iv = $paramIv;
            }
        }
    }

    /**
     * 加密一个非负整数 ID
     *
     * @param int $id 业务 ID，必须为 0 或正整数（注意：不要传入超过 PHP_INT_MAX 的值）
     *
     * @return string URL-safe 密文（+→-、/→_，保留 = 填充），可直接放进 URL 或二维码
     * @throws InvalidArgumentException ID 为负数时抛出
     * @throws RuntimeException         底层加密失败时抛出（如密钥长度非法）
     */
    public function encrypt(int $id): string
    {
        if ($id < 0) {
            throw new InvalidArgumentException('ID 不能为负数，当前值: ' . $id);
        }

        return $this->run('加密', function () use ($id) {
            // 与 Go 的 strconv.FormatUint 对齐：明文为 ID 的十进制字符串
            return (new SM4($this->sm4Config((string)$id)))->encrypt();
        });
    }

    /**
     * 解密一个 ID 密文
     *
     * 兼容多种输入形态（均为严格口径的超集，不影响与 Go 互通）：
     *   - URL-safe（-、_）或标准 Base64（+、/）；
     *   - 丢失 = 填充的密文；
     *   - 首尾或中间被换行、空格分隔的密文（如二维码扫描、复制粘贴带入的空白）。
     *
     * @param string $cipher 密文
     *
     * @return int 解密出的 ID（0 或正整数）
     * @throws RuntimeException 密文非法、明文不是纯数字、明文超出 PHP_INT_MAX（无法用 int 表示）或底层解密失败时抛出
     */
    public function decrypt(string $cipher): int
    {
        // 归一化：去空白 + 补回丢失的 = 填充；+/-、_// 的替换由 SM4 的 URL-safe 解码完成
        $cipher = preg_replace('/\s+/', '', $cipher);
        $mod    = strlen($cipher) % 4;
        if ($mod !== 0) {
            $cipher .= str_repeat('=', 4 - $mod);
        }

        $plain = $this->run('解密', function () use ($cipher) {
            return (new SM4($this->sm4Config($cipher)))->decrypt();
        });

        if (!preg_match('/^\d+$/', $plain)) {
            throw new RuntimeException('解密结果不是合法的 ID（应为纯数字十进制字符串），密文、密钥或算法口径可能有误');
        }

        // PHP 的 int 为有符号 64 位，无法表示超出 PHP_INT_MAX 的 uint64。
        // 必须先按字符串比较（strcmp，不能用数值比较，大数会被转成 float 丢失精度），不能静默截断。
        $plain  = ltrim($plain, '0');
        $maxStr = (string)PHP_INT_MAX;
        if ($plain !== '' && (strlen($plain) > strlen($maxStr)
                || (strlen($plain) === strlen($maxStr) && strcmp($plain, $maxStr) > 0))) {
            throw new RuntimeException('解密结果超出 PHP_INT_MAX，无法用整数表示: ' . $plain);
        }

        return (int)$plain;
    }

    /**
     * 解密一个业务 ID 密文，要求结果为正整数
     *
     * 业务实体 ID 恒为正（0 不是合法的业务 ID），用于在解密层直接拦截 0 值，
     * 避免调用方拿到 0 后再传给 ORM 引发出错难查的问题。
     *
     * @param string $cipher 密文
     *
     * @return int 解密出的正整数 ID
     * @throws RuntimeException 结果为 0，或 decrypt() 中的任何异常
     */
    public function decryptNonZero(string $cipher): int
    {
        $id = $this->decrypt($cipher);

        if ($id === 0) {
            throw new RuntimeException('解密结果为 0，业务实体 ID 必须为正整数');
        }

        return $id;
    }

    // ---------------------------------------------------------------------
    // 内部方法
    // ---------------------------------------------------------------------

    /**
     * 组装传给 SM4 的配置
     *
     * 注意：key / iv 为空字符串时必须省略，不能显式传空值——
     * 否则会覆盖 SM4 的默认密钥，导致「未配置任何密钥时用 0 长度密钥」的错误。
     *
     * @param string $text 待加密的 ID 明文 / 待解密的密文
     *
     * @return array SM4 构造配置
     */
    private function sm4Config(string $text): array
    {
        $config = [
            'text'     => $text,
            'mode'     => 'CBC',
            'encoding' => SM4::ENCODING_BASE64_URL_PAD,
        ];

        if ((string)$this->key !== '') {
            $config['key'] = $this->key;
        }
        if ((string)$this->iv !== '') {
            $config['iv'] = $this->iv;
        }

        return $config;
    }

    /**
     * 读取 Yii params 中的单项配置
     *
     * Yii 未安装（纯 PHP 环境）、应用未初始化、键不存在或值为 null 时返回空串，交由上层走 SM4 默认值；
     * 键存在但类型错误（int / 数组等）时抛异常——静默回落到随源码分发的默认密钥会掩盖误配置，
     * 与类注释「需要真正保密时必须覆盖 key / iv」的安全约定冲突。
     *
     * @param string $name 配置项名：key / iv
     *
     * @return string 配置值，未配置时为空字符串
     * @throws InvalidArgumentException 配置存在但不是字符串时抛出
     */
    private static function param(string $name): string
    {
        if (!class_exists('Yii', false) || \Yii::$app === null) {
            return '';
        }

        $value = isset(\Yii::$app->params[self::PARAMS_KEY][$name])
            ? \Yii::$app->params[self::PARAMS_KEY][$name] : null;

        // null 视为「未配置」，保留 params 里 'key' => null 占位的写法
        if ($value === null) {
            return '';
        }

        if (!is_string($value)) {
            throw new InvalidArgumentException("params['" . self::PARAMS_KEY . "']['" . $name . "'] 配置类型错误，必须为字符串，当前为 " . gettype($value));
        }

        return $value;
    }

    /**
     * 执行 SM4 加解密并把底层异常统一包装为 RuntimeException
     *
     * 说明：这里包装的是「密文数据处理失败」一类错误；调用方传错参数（如负数 ID）
     * 已在入口处直接抛 InvalidArgumentException，两种异常语义不同，方便调用方区分处理。
     *
     * @param string   $action 动作名，用于异常信息：加密 / 解密
     * @param callable $fn     实际执行 SM4 加解密的闭包
     *
     * @return string SM4 的返回值
     * @throws RuntimeException
     */
    private function run(string $action, callable $fn): string
    {
        try {
            return (string)$fn();
        } catch (Throwable $e) {
            throw new RuntimeException('ID ' . $action . '失败：' . $e->getMessage(), 0, $e);
        }
    }
}
