# jcbase-yii2 IdCipher 组件方案（最终实现版）

> 用途：对齐 jcbaseGo `component/security/id.go` 的 `IDCipher`，为 PHP 侧提供"对外 ID 加密"能力——把自增 ID 加密成适合放进 URL、二维码等对外暴露位置的短密文。
> 方案日期：2026-12-29（本文档为实施完成后的最终版，替代原"改造方案"草稿）

## 一、背景与目标

- jcbase-yii2 已有 `src/components/SM4.php`（CBC/ECB、PKCS7、多编码、OpenSSL 优先降级纯 PHP），默认 key/iv 与 jcbaseGo 完全一致。
- jcbaseGo 的 `IDCipher` 只是在 SM4 之上做的薄封装：**SM4-CBC + Std Base64 + `+→-`、`/→_` 替换且保留 `=` 填充**。
- 本次在 jcbase-yii2 新增同语义的 `IdCipher`，不复制 SM4 算法，只复用现有 `SM4` 组件；同时顺手完善了 `SM4` 自身的健壮性。

## 二、算法口径（与 jcbaseGo 逐字节一致）

| 项        | 取值                                                        |
| -------- | --------------------------------------------------------- |
| 算法/模式    | SM4-CBC                                                   |
| key / iv | `jcbase.sm4_key__` / `jcbase.sm4_iv___`（即 SM4 组件默认值）        |
| 填充       | PKCS7                                                     |
| 明文       | ID 的十进制字符串（`strconv.FormatUint` 等价于 `(string) $id`）       |
| 编码       | `SM4::ENCODING_BASE64_URL_PAD`（Std Base64 再 `+→-`、`/→_`，保留 `=`，等价 Go `base64.URLEncoding`） |
| 解密       | 超集兼容：URL-safe 与标准 Base64 均可、丢失 `=` 可解、含空白可解 |

## 三、实现内容

### 1. `src/components/IdCipher.php`（新增）

- 命名空间：`Jcbowen\JcbaseYii2\components`；仅依赖 `SM4`，未改动其算法。
- PHP 版本约束：`>=7.2.0 <8.0.0`，未使用任何 8.x 语法。
- 每个方法具备函数级注释（函数名、参数、返回值、异常、使用示例）。

| 方法                                    | 对应 jcbaseGo        | 说明                                                    |
| ------------------------------------- | ------------------ | ----------------------------------------------------- |
| `__construct(array $config = [])`     | `NewIDCipher(sm4)` | `key`/`iv` 可选覆盖；来源优先级：构造参数 > `params['idCipher']` > SM4 默认值 |
| `encrypt(int $id): string`            | `EncryptUint64`    | URL-safe 密文；`$id < 0` 抛 `InvalidArgumentException` |
| `decrypt(string $cipher): int`        | `DecryptUint64`    | 明文必须为 0 或正整数字符串；溢出按字符串比较（`strcmp`）抛异常，不静默截断 |
| `decryptNonZero(string $cipher): int` | `DecryptIDNonZero` | 结果为 0 时抛异常（业务实体 ID 恒为正）                        |

实现要点：

1. **配置来源**：构造参数优先级最高；其次读 `Yii::$app->params['idCipher']['key'/'iv']`（`Yii` 未安装或应用未初始化时自动跳过，组件不依赖框架也能用）；最后落到 SM4 默认值。key/iv 为空时必须省略不传给 SM4，避免空值覆盖默认密钥。
2. **异常约定**：入参错误（负数 ID）抛 `InvalidArgumentException`；密文数据问题（解密失败、明文非数字、溢出）统一包装为 `RuntimeException` 并保留原始异常为 `previous`。调用方可区分"传错了"和"密文有问题"。
3. **与 Go 的有意差异**：Go `util.EncryptID` 失败时降级返回原 ID 字符串；PHP 侧作为库失败一律抛异常，由调用方决定是否降级。已写入类注释。
4. **安全边界**：默认密钥随源码分发且固定 IV 导致密文确定——解决的是"不暴露自增 ID、防遍历"，不提供机密性；需要保密时由项目覆盖 key/iv 并保持 Go 侧同步。已写入类注释与 README。
5. 与包内 `Util::encryptId()`（AES 版、去掉 `=`）口径不同，类注释已标明不可混用。

### 2. `src/components/SM4.php`（顺手完善）

- **编码名体系**：新增语义清晰的名称与类常量，旧名作为别名保留、行为完全一致：
  - `Base64`（= `Std`，保留填充）
  - `Base64NoPad`（= `Raw`，去掉填充；注释明确 Raw 并非"原始字节"）
  - `Base64URL`（= `RawURL`，URL-safe 去填充）
  - `Base64URLPad`（**新增档位**，URL-safe 保留填充，即 Go `base64.URLEncoding`，`IdCipher` 直接使用）
  - `Hex`
- **严格解码**：`base64_decode` 改为严格模式并先去除空白。修复前非法字符被静默丢弃后报出误导性的"密文长度非法"，现在直接报"密文不是合法的 Base64 字符串"。
- **未知编码名抛异常**：修复前会静默按 `Std` 处理。
- **Hex 解码校验**：`hex2bin` 返回 false 时抛明确异常。
- **64 位守卫**（`SM4Core.php`）：算法用 32 位字位运算，32 位 PHP 上会静默算错，现显式拦截报错。
- 以上均不改变正常输入的加解密结果；默认 key/iv 与历史密文兼容性未动。

### 3. 测试（保留入库）

- 依赖：`composer.json` 的 `require-dev` 增加 `"phpunit/phpunit": "^8.5 || ^9.6"`（8.5 支持 PHP ≥7.2，与包下限一致），新增 `autoload-dev` 指向 `tests/`；本机实测安装 9.6.39。
- 配置：新增 `phpunit.xml.dist`（bootstrap 指向 `vendor/autoload.php`，`cacheResult=false`）；`.gitignore` 增加 `.phpunit.result.cache`。
- `tests/IdCipherTest.php`（14 用例）：Go 基准值 6 组逐字节一致（含纯 PHP 驱动）、输出 URL-safe 且 ≤64 字符、往返（0/1/193/PHP_INT_MAX 等）、标准 Base64 兼容、宽容输入（丢 `=`/含空白）、非法密文/非数字明文/溢出/负数/错误密钥/非法 key 长度均抛异常、`decryptNonZero` 拦截 0、配置优先级（构造参数 > params > 默认值、单项缺省回落）。
- `tests/SM4Test.php`（19 用例）：国标向量（GM/T 0002-2012，注意 PKCS7 会补整块，比对首个分组）、双驱动密文一致且互解、8 种编码名往返、别名等价、`Base64URLPad` = Std 做 URL 替换、未知编码/非法 key/IV/非法 Base64/非法 Hex/篡改密文均抛异常、空白容错、`selfTest()` 通过。
- 基准值（jcbaseGo `IDCipher::EncryptUint64` 实算，PHP 侧双向验证一致）：

| ID         | 密文                                |
| ---------- | --------------------------------- |
| 1          | `bww7PdMXlWaFidU7SmsKOA==`        |
| 2          | `b1tvoDtxXUQK2dilKR3DqQ==`        |
| 10         | `7Punwsi0lyQg1_YiEuDfqA==`（含 `_`） |
| 193        | `cSHlPi3w4JXdWHfLTfTD9w==`        |
| 999        | `WlfaYD_O7PEAjnIIVMlfbA==`（含 `_`） |
| 4294967295 | `5WdvqTpI2WmMUtTkDJ-Z2Q==`（含 `-`） |

运行方式：`composer update` 后执行 `vendor/bin/phpunit`，预期 `OK (33 tests, 102 assertions)`。

### 4. README 同步

- "已实现功能"增加 ID 加解密一项。
- SM4 小节增加编码格式对照表（含等价 Go 写法）。
- 新增"6. ID 加解密使用（IdCipher）"小节：用法、密钥来源优先级、异常与安全边界说明。

## 四、验收清单（已完成）

- [x] `IdCipher.php` 存在，仅依赖现有 `SM4`，无 PHP 8 语法
- [x] `vendor/bin/phpunit` 全绿（33 tests / 102 assertions），基准值 6 组全部一致
- [x] `SM4::$forcePurePhp = true` 路径同样通过
- [x] README 已同步
- [x] 所有方法具备函数级注释（函数名、参数、返回值、异常、使用示例）
- [x] 未做任何 git 提交/推送

## 五、下游接入方式（不在本次范围）

下游项目执行 `composer update jcbowen/jcbase-yii2` 拉到新版后，即可直接使用：

```php
use Jcbowen\JcbaseYii2\components\IdCipher;

$cipher = (new IdCipher())->encrypt($id);   // URL-safe 密文
$id     = (new IdCipher())->decrypt($cipher);
```

如需覆盖密钥，在项目 `params.php` 配置 `idCipher.key` / `idCipher.iv`（Go 侧需同步覆盖，否则无法互解），详见 README「ID 加解密使用」小节。
