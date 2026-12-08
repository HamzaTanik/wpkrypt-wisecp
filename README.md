# wpkrypt WISECP modülü

WISECP kurulumunuzdan müşterilerinize WhatsApp bildirimleri ve kayıtta WhatsApp telefon doğrulaması (OTP) gönderen ücretsiz ve açık kaynak modül. Mesajlar [wpkrypt](https://wpkrypt.com.tr) hesabınıza bağlı WhatsApp numaranızdan gider; kullanmak için bir wpkrypt hesabı ve `messages:send` izinli API anahtarı gerekir.

*Free, open-source WISECP module that sends WhatsApp notifications and registration phone verification codes through a [wpkrypt](https://wpkrypt.com.tr) account. Documentation below is in Turkish.*

- Sürüm: **1.2.0** · Paket: [Releases](../../releases) sayfasındaki ZIP dosyası
- API belgeleri: [api.wpkrypt.com.tr/openapi.json](https://api.wpkrypt.com.tr/openapi.json)
- Lisans: [MIT](LICENSE). “wpkrypt” adı ve logosu lisansa dahil değildir.

Hata bildirimi ve önerileriniz için bu depoda issue açabilirsiniz. Güvenlik açıklarını issue yerine destek kanalımızdan bildirin.

---

Modül sürümü **1.2.0**, hedef sürüm **WISECP 5.0**. [Resmî sürüm notları](https://releases.wisecp.com/wisecp/5.0)

## Kurulum

1. WISECP yönetiminde **Araçlar → Eklentiler → Yeni Eklenti Yükle** ekranına `wpkrypt-wisecp-1.2.0-panel.zip` dosyasını doğrudan verin. Elle kurulum için ZIP’i açıp içindeki `coremio/modules/Addons/Wpkrypt` dizinini WISECP kurulumunuzun aynı yoluna kopyalayın.
2. WISECP yönetiminde **wpkrypt** modülünü etkinleştirin. Modül `https://api.wpkrypt.com.tr` adresini kullanır.
3. `messages:send` izinli API anahtarını girin. wpkrypt hesabında aktif paket, yeterli kredi ve bağlı bir WhatsApp cihazı bulunmalı. Gönderici cihazını isteğe bağlı olarak belirtin.
4. Fatura ve ödeme, destek ve hizmet bildirimlerini açın. WISECP cron işçisinin çalıştığını kontrol edin.

## Test

Bildirimleri size ait bir WhatsApp numarasına göndermek için test müşterisinin telefonunu ülke koduyla kaydedin. Ödeme için test faturası, hizmet işlemleri için gerçek kaynak sağlamayan bir test ürünü kullanın.

| Grup | Bildirim |
|---|---|
| Fatura ve ödeme | Fatura oluşturma ve faturanın ödenmiş durumuna geçmesi |
| Destek | Müşteri veya personel tarafından talep açılması ve personel yanıtı |
| Hizmet | Etkinleşme, askıya alma, yeniden etkinleşme ve sonlandırma |

Hizmet durum bildirimleri WISECP’de kaydedilen durumu izler. Sağlayıcı sunucusundaki işlemin doğrulanması ayrı bir adımdır. Bildirimler Türkçe veya İngilizce gönderilir. WISECP kuyruğunda müşteri ve olay kimliği tutulur. Telefon numarası gönderim sırasında okunur. Destek içeriği, API anahtarı ve telefon numarası iş yüküne eklenmez. API anahtarı WISECP’nin kurulum anahtarıyla şifrelenir.

Her olaydan sonra WISECP cron işinin sonucundaki `message_id` değerini wpkrypt mesaj kayıtlarıyla eşleştirin. HTTP `202`, isteğin kuyruğa alındığını gösterir. Teslimi wpkrypt’te **Teslim edildi** veya **Okundu** durumuyla ve alıcı WhatsApp hesabındaki mesajla doğrulayın. Gönderim isteğinin sonucu belirsiz kalırsa iş otomatik tekrar denenmez.

## Kayıtta WhatsApp ile telefon doğrulama

1. 1.2.0 ZIP’inden `coremio/modules/Addons/Wpkrypt` dosyalarını güncelleyin. Kayıtlı API anahtarını korumak için mevcut kurulumda `config.php` dosyasını saklayın. `shared` dizinini de kopyalayın.
2. 1.1.0 sürümünden geçiyorsanız WISECP SMS ayarlarında daha önce seçtiğiniz **wpkrypt WhatsApp OTP** sağlayıcısını kaldırın veya önceki SMS sağlayıcınızı seçin. Yeni kayıt doğrulamasında WISECP’nin ayrıca **SMS ile doğrula** seçeneğini açık bırakmayın.
3. WISECP’de kayıt formunda cep telefonu alanını zorunlu yapın. wpkrypt eklentisinde **Kayıtta WhatsApp telefon doğrulaması** seçeneğini açın. Kod uzunluğu 4–10 (varsayılan 6), geçerlilik 60–900 saniye (varsayılan 300) ve isteğe bağlı marka en çok 30 karakterdir.
4. Yönetici oturumu kapalı ayrı bir tarayıcıda kayıt sayfasını açın. Bağlantıdan WhatsApp doğrulama sayfasını açın, ülke koduyla telefonunuzu doğrulayın ve kayıt formuna dönüp aynı numarayla devam edin. Kurulumunuzun varsayılan adresinde doğrulama sayfası `/addon/Wpkrypt` yolundadır.

Modül kodu üretir, WISECP oturumunda özet olarak saklar ve doğrular. wpkrypt `POST /api/v1/otp` yalnızca iletir. Kayıt kancası, girilen numaranın doğrulanan numarayla eşleşmesini ister. Bu kontrol WISECP’nin kendi SMS doğrulama durumunu değiştirmez. Beş yanlış denemeden sonra yeni kod gerekir. Yeni gönderim en az 60 saniye bekler ve API’nin `Retry-After` süresine uyar. Ağ hatasında aynı idempotency anahtarıyla en fazla iki tekrar yapılır.

[WISECP müşteri hesabı kancaları](https://dev.wisecp.com/en/customer-account-hooks) · [WISECP eklenti köprüsü](https://dev.wisecp.com/en/the-client-area-bridge) · [wpkrypt OpenAPI](https://api.wpkrypt.com.tr/openapi.json)
