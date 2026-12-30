# jcbase-yii2

yii2基础扩展库，提供一些常用公共方法、基础控制器、常用工具的封装，节约yii2项目的开发时间。

[![Latest Stable Version](https://img.shields.io/packagist/v/jcbowen/jcbase-yii2.svg)](https://packagist.org/packages/jcbowen/jcbase-yii2)
[![Total Downloads](https://img.shields.io/packagist/dt/jcbowen/jcbase-yii2.svg)](https://packagist.org/packages/jcbowen/jcbase-yii2)

### 已实现功能（未全部展示，更多功能请查看源码）

* 全局变量$_GPC，合并存放了web请求中传递给服务器的get、post、json数据
* 全局变量$_B，系统中的公共变量都会存到其中
* web基础控制器
* 控制台基础控制器
* 数据模型基础活动类，实现update/insert时自动更新updated_at字段和created_at字段等功能
* 错误码定义类
* 验证码显示、扩展
* AES加解密
* SM4加解密（国密，OpenSSL 不支持时自动降级到纯 PHP 实现）
* ID 加解密（IdCipher，SM4-CBC + URL-safe Base64，与 Go 共享库 jcbaseGo 的 IDCipher 逐字节互通）
* 基础工具包
* CRUD类封装
* 默认附件表数据模型
* 文件上传类封装（本地/腾讯云cos/阿里云oss）
* get/post/socket请求封装
* 图片操作类封装
* 安全过滤类封装
* 模版引擎封装
* 路由优化封装
* 多平台短信发送（云通讯等）
* 支付通知数据处理
* 拼音转换功能
* 二维码生成
* Redis操作封装
* 地区代码处理
* 日历功能
* 字段过滤
* 内容处理
* 通信相关功能
* Excel处理
* 天气相关功能
* 缓存操作封装
* 支持配置字段类型，在toSave以及不asArray的actionDetail中自动转换字段类型（支持json/json&base64/serialize/round_money/rich_text类型）
* 组件数组访问支持

### 安装

```shell
composer require jcbowen/jcbase-yii2
```

#### 环境要求

- PHP版本：>=7.2.0 <8.0.0
- 需安装的PHP扩展：
  - openssl
  - curl
  - json
  - mbstring
  - simplexml
  - bcmath
  - libxml
  - pdo
  - iconv
  - gd
  - imagick

#### 依赖说明

安装后会自动安装以下依赖：
- yiisoft/yii2-redis ^2.0.18
- guzzlehttp/guzzle ^6.2 || ^7.0
- phpoffice/phpspreadsheet ^1.29.1
- aliyuncs/oss-sdk-php ~2.4
- qcloud/cos-sdk-v5 ^2.5
- wechatpay/wechatpay ^1.4
- tencentcloud/tencentcloud-sdk-php ^3.0

### 配置说明

加入到params.php或者params-local.php中

```php
return [
    // 基础设置
    'setting'    => [
        'fileMode' => 755 // 文件权限
    ],
    
    // 域名配置
    'domain'     => [
        'frontend'         => 'https://frontend.domain.cn/', // 业务端域名，又称前端域名
        'backend'          => 'https://backend.domain.cn/', // 管理端域名
        'attachment_local' => 'https://frontend.domain.cn/', // 本地附件访问域名，一般推荐为业务端域名
        'attachment'       => 'https://frontend.domain.cn/', // 远程附件访问域名，为空时等于本地附件访问域名
    ],
    
    // 文件上传配置
    'jcFile' => [
        'attachmentRoot'      => '@frontend/web', // 附件本地存储根目录(不包含附件目录名，默认为：@webroot)
        'attachmentModel'     => 'Jcbowen\JcbaseYii2\models\AttachmentModel', // 附件表模型，表中字段与默认字段名称不一致时需配置attachmentFieldsMap
        'attachmentFieldsMap' => [ // 附件表字段映射，默认为空，表示使用默认字段名称
            'id'         => 'id', // 主键，递增ID
            'sid'        => 'sid', // 附件所属站点
            'sid_sub'    => 'sid_sub', // 附件所属子站点
            'group_id'   => 'group_id', // 分组ID
            'appid'      => 'appid', // 应用id
            'uid'        => 'uid', // 上传用户
            'mid'        => 'mid', // 上传会员
            'type'       => 'type', // 附件类型
            'size'       => 'size', // 附件尺寸
            'width'      => 'width', // 图片宽度(像素)
            'height'     => 'height', // 图片高度(像素)
            'md5'        => 'md5', // 文件md5
            'filename'   => 'filename', // 附件上传时的文件名
            'attachment' => 'attachment', // 附件相对路径
            'is_display' => 'is_display', // 是否在选择器中显示
            'deleted_at' => 'deleted_at', // 删除时间
            'updated_at' => 'updated_at', // 更新时间
            'created_at' => 'created_at', // 上传时间
        ],
        'remoteConfig'        => [
            'cos' => [
                'secretId'  => '', // 腾讯云cos secretId
                'secretKey' => '', // 腾讯云cos secretKey
                'bucket'    => '', // 腾讯云cos bucket
                'region'    => '', // 腾讯云cos region
                'url'       => '' // 腾讯云cos url
            ],
            'oss' => [
                'AccessKeyId'     => '', // 阿里云oss AccessKeyId
                'AccessKeySecret' => '', // 阿里云oss AccessKeySecret
                'endpoint'        => '', // 阿里云oss Server
                'bucket'          => '', // 阿里云oss Bucket
            ],
        ]
    ],
    
    // 附件配置
    'attachment' => [
        'dir'        => 'attachment', // 本地附件目录名，默认为attachment
        'isRemote'   => 0, // 是否启用远程附件 0不启用 1启用
        'remoteType' => 'cos', // 远程附件类型，cos代表腾讯云cos，qiniu代表七牛云存储，oss代表阿里云oss
    ],
    
    // 上传配置
    'upload'     => [
        'image' => [// 图片上传配置
            'extensions' => [// 允许上传的文件后缀
                'gif',
                'jpg',
                'jpeg',
                'png',
                'bmp',
                'ico'
            ],
            'limit'      => 1024, // 上传的文件大小限制，单位：kB，0为不限制

            // ---------- 图片特有配置 ----------/
            'thumb'      => 0, // 是否开启图片压缩功能 0不开启 1开启
            'width'      => 150, // 图片压缩后的宽度
        ]
    ],
    
    // 短信配置
    'SmsConfig'  => [
        'type'       => 'YunTongXun', // 短信类型，aliyun代表阿里云短信，qcloud代表腾讯云短信，YunTongXun代表云通讯短信
        'YunTongXun' => [
            'AccountSid'   => '',
            'AccountToken' => '',
            'AppId'        => '',
            'ServerIP'     => 'app.cloopen.com',
            'ServerPort'   => '8883',
            'SoftVersion'  => '2013-12-26',
            'BodyType'     => 'json',
            'enableLog'    => true,
            'logPath'      => '@runtime/log/sms-ytx.txt',
        ]
    ],
    
    // 微信小程序配置
    'WeChatMiniProgramConfig' => [
        'app_id'                  => '', // 微信小程序AppID
        'mchId'                   => '', // 微信商户号
        'merchantCertificateSerial' => '', // 微信商户证书序列号
        'apiKey'                  => '', // 微信支付API v3密钥
        'notifyUrl'               => '', // 微信支付回调地址

        // 以下为「微信支付公钥」相关配置，均为可选项，不配置则按原有「平台证书」方式运行
        'platformPublicKeyId'     => '', // 微信支付公钥ID，形如 PUB_KEY_ID_xxx，在商户平台->API安全查看
        'platformKeyMode'         => 'auto', // 平台密钥模式：auto(自动探测,推荐)/certificate(仅平台证书)/publicKey(仅微信支付公钥)
        // 'platformPublicKeyFile'   => 'pub_key.pem', // 可选，公钥文件名或绝对路径
        // 'platformCertificateFile' => 'cert.pem', // 可选，平台证书文件名或绝对路径
    ],
    
    // 支付宝配置
    'alipay' => [
        'app_id'                   => '', // 支付宝AppID
        'rsaPrivateKeyFile'        => '@cert/alipay/rsa_private_key.txt', // 商户私钥文件路径
        'alipayRsaPublicKeyFile'   => '@cert/alipay/alipay_rsa_public_key.txt', // 支付宝公钥文件路径
        'notifyUrl'                => '', // 支付宝回调地址
    ],
    
    // 客户端白名单路由配置（用于客户端history模式）
    'clientWhiteRoute' => [
        '^api/', // API路由白名单
        '^admin/', // 管理端路由白名单
        '^login$', // 登录页白名单
    ],
]
```

### 使用示例

#### 1. Web基础控制器使用

```php
<?php

namespace app\controllers;

use Jcbowen\JcbaseYii2\base\WebController;
use Yii;

class SiteController extends WebController
{
    public function actionIndex()
    {
        // 可以直接使用 $_GPC 获取所有请求参数
        $id = $_GPC['id'];
        
        // 返回JSON响应
        return Yii::$app->response->data = [
            'id' => $id,
            'message' => 'Hello World',
        ];
    }
}
```

#### 2. CRUD类封装使用

```php
<?php

namespace app\controllers;

use Jcbowen\JcbaseYii2\base\WebController;
use Jcbowen\JcbaseYii2\components\CurdActionTrait;

class UserController extends WebController
{
    use CurdActionTrait;
    
    // 配置模型类
    public $modelClass = 'app\models\User';
    
    // 配置搜索模型类
    public $searchModelClass = 'app\models\UserSearch';
    
    // 自定义列表页字段
    public $listFields = ['id', 'username', 'email', 'created_at'];
    
    // 自定义详情页字段
    public $detailFields = ['id', 'username', 'email', 'created_at', 'updated_at'];
}
```

#### 3. 文件上传使用

```php
<?php

namespace app\controllers;

use Jcbowen\JcbaseYii2\base\WebController;
use Jcbowen\JcbaseYii2\components\File;

class UploadController extends WebController
{
    public function actionImage()
    {
        $file = new File();
        $result = $file->upload('image');
        
        if ($result['code'] == 0) {
            return $this->jsonReturn([
                'url' => $result['data']['url'],
                'message' => '上传成功',
            ]);
        } else {
            return $this->jsonReturn([], $result['code'], $result['message']);
        }
    }
}
```

#### 4. AES加解密使用

```php
<?php

use Jcbowen\JcbaseYii2\components\AES;

// 加密
$key = 'your-aes-key';
$iv = 'your-aes-iv';
$text = '需要加密的内容';
$encrypted = AES::encrypt($text, $key, $iv);

// 解密
$decrypted = AES::decrypt($encrypted, $key, $iv);
```

#### 5. SM4加解密使用

SM4 为国密算法，OpenSSL 要 1.1.1 及以上才支持；CentOS 7 默认的 OpenSSL 1.0.2 没有该算法。
组件会自动探测环境：支持时走 OpenSSL，不支持时自动降级到内置的纯 PHP 实现，两条路径的密文完全互通。

编码格式（推荐使用语义清晰的新名称，旧名称 Std / Raw / RawURL 作为别名保留、行为完全一致）：

| 名称 | 说明 | 等价 Go 写法 |
| --- | --- | --- |
| `Base64`（旧名 `Std`） | 标准 Base64，保留 `=` 填充 | `base64.StdEncoding` |
| `Base64NoPad`（旧名 `Raw`） | 标准 Base64，去掉填充 | `base64.RawStdEncoding` |
| `Base64URL`（旧名 `RawURL`） | URL-safe（+→-、/→_），去掉填充 | `base64.RawURLEncoding` |
| `Base64URLPad` | URL-safe（+→-、/→_），保留填充 | `base64.URLEncoding` |
| `Hex` | 十六进制小写 | `hex.EncodeToString` |

```php
<?php

use Jcbowen\JcbaseYii2\components\SM4;

// 加密
$encrypted = (new SM4([
    'text'     => '需要加密的内容',
    'key'      => 'jcbase.sm4_key__', // 密钥，必须16字节
    'iv'       => 'jcbase.sm4_iv___', // 初始化向量，必须16字节（ECB模式不需要）
    'mode'     => 'CBC',              // 加密模式，CBC / ECB
    'encoding' => 'Base64',           // 输出编码，见上表
]))->encrypt();

// 解密
$decrypted = (new SM4([
    'text'     => $encrypted,
    'key'      => 'jcbase.sm4_key__',
    'iv'       => 'jcbase.sm4_iv___',
]))->decrypt();

// 部署到新服务器后建议先跑一次环境自检，不通过会抛异常
print_r(SM4::selfTest());
// ['driver' => 'pure-php', 'opensslSm4' => false, 'vector' => true, ...]
```

> 注意：旧版本存在「手动 PKCS7 填充 + OpenSSL 默认再填一次」的双重填充缺陷，现已修复为标准单次 PKCS7 填充。
> 旧版本产生的历史密文与本版本不兼容，需先解密后重新加密迁移。

#### 6. ID 加解密使用（IdCipher）

`IdCipher` 用于把自增 ID 加密成适合放进 URL / 二维码的短密文，与 Go 共享库 jcbaseGo 的 `IDCipher` 逐字节互通
（SM4-CBC + URL-safe Base64、保留 `=` 填充），App / Go / PHP 三端可互解。

```php
<?php

use Jcbowen\JcbaseYii2\components\IdCipher;

// 加密（默认密钥，与 jcbaseGo 一致）
$cipher = (new IdCipher())->encrypt(193);        // cSHlPi3w4JXdWHfLTfTD9w==
$id     = (new IdCipher())->decrypt($cipher);    // 193

// 业务 ID 恒为正，用 decryptNonZero 直接拦截 0 值
$hid   = (new IdCipher())->decryptNonZero($cipher);

// 拼进 URL、二维码等对外暴露的内容
$qr = 'https://example.com/detail?id=' . (new IdCipher())->encrypt($id);
```

密钥来源（优先级从高到低）：构造参数 > `params.php` 配置 > SM4 默认值。多项目建议覆盖密钥：

```php
// params.php 或 params-local.php
return [
    'idCipher' => [
        'key' => '0123456789abcdef', // 16 字节
        'iv'  => 'fedcba9876543210', // 16 字节
    ],
];

// 构造参数优先级更高
$c = new IdCipher(['key' => '0123456789abcdef', 'iv' => 'fedcba9876543210']);
```

> 注意：
> - 解密对密文宽容：URL-safe 与标准 Base64 均可、丢失 `=` 填充可解、含空白（换行/空格）可解；
>   加密失败、明文非 ID、超出 PHP_INT_MAX 时抛异常（入参错误抛 `InvalidArgumentException`，其余为 `RuntimeException`）。
> - 与 Go 的差异：Go 的 `util.EncryptID` 失败时降级返回原 ID，本组件一律抛异常，是否降级由调用方决定。
> - 安全边界：默认密钥随源码分发且加密结果确定（同一 ID 密文恒定），它解决的是「不暴露自增 ID、防遍历」，
>   不提供机密性；需要保密时必须覆盖 key / iv，并保持 Go 侧同步覆盖。
> - 与 `Util::encryptId()`（AES 版、去掉 `=` 填充）口径不同，两者不可混用。

#### 7. Redis操作使用

```php
<?php

use Jcbowen\JcbaseYii2\components\Redis;

// 获取Redis实例
$redis = new Redis();

// 设置值
$redis->set('key', 'value');

// 获取值
$value = $redis->get('key');

// 设置带过期时间的值
$redis->setex('key', 3600, 'value');

// 哈希表操作
$redis->hset('hash', 'field', 'value');
$hashValue = $redis->hget('hash', 'field');
```

#### 8. Excel处理使用

```php
<?php

use Jcbowen\JcbaseYii2\components\Excel;

// 导出Excel
$excel = new Excel();
$data = [
    ['id' => 1, 'name' => '张三', 'email' => 'zhangsan@example.com'],
    ['id' => 2, 'name' => '李四', 'email' => 'lisi@example.com'],
];
$headers = ['ID', '姓名', '邮箱'];
$excel->export($data, $headers, '用户列表');

// 导入Excel
$excel = new Excel();
$filePath = 'path/to/excel.xlsx';
$data = $excel->import($filePath);
```
