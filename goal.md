<div dir="rtl" style="text-align: right">

# وضعیت فعلی پروژه و تصمیمات معماری ربات نوبیتکس


## ۱. هدف اصلی پروژه

ساخت یک ربات معاملاتی توسعه‌پذیر برای بازار ارزهای دیجیتال با قابلیت استفاده از استراتژی‌های مختلف.

- بازار فعلی: Nobitex Spot
- حالت فعال و هدف فاز فعلی: Snapshot. تکمیل کامل مسیر Snapshot قبل از هرگونه کار بر روی Delta الزامی است.
- حالت Delta در حال حاضر تنها دارای زیرساخت است: SubscriptionManager، تفکیک OrderBookMode، بخشی از منطق Recovery و Offset در NobitexWebSocketClient. پیاده‌سازی کامل Delta فقط پس از تکمیل Snapshot و در صورتی که ترافیک سرور بالا برود انجام خواهد شد.
- بدون معاملات اهرمی و تعهدی
- پشتیبانی از چندین جفت‌ارز به‌صورت هم‌زمان
- قابلیت افزودن بازارها و صرافی‌های دیگر در آینده
- قابلیت استفاده از چند استراتژی مستقل و ترکیبی
- امکان بک‌تست، Paper Trading و ارزیابی عملکرد استراتژی‌ها
- اجرای معاملات واقعی فقط پس از تأیید عملکرد سیستم

## ۲. معماری کلی موردنظر

اجزای اصلی سیستم:

1. Data Provider: دریافت داده از صرافی
2. Market Data Engine: دریافت، پردازش و ذخیره اطلاعات بازار
3. Market Analysis: تحلیل بازار و محاسبه شاخص‌ها
4. Market Regime Detector: تشخیص وضعیت بازار
5. Strategy Engine: اجرای استراتژی‌های مستقل
6. Signal Manager: مدیریت و تجمیع سیگنال‌ها
7. Risk Manager: مدیریت ریسک و سرمایه
8. Simulation / Backtest: شبیه‌سازی معاملات و ارزیابی استراتژی‌ها
9. Execution Engine: اجرای سفارش‌ها در آینده
10. Reporting / Telegram: گزارش وضعیت و ارسال اعلان

معماری باید به‌گونه‌ای باشد که اضافه‌کردن استراتژی جدید یا منبع داده جدید، نیازمند بازنویسی بخش‌های اصلی سیستم نباشد.

## ۳. وضعیت فعلی زیرساخت داده

کلاس‌های موجود:

- NobitexHttpClient
- NobitexWebSocketClient
- SubscriptionManager
- MarketDataManager
- MarketDataMessageRouter
- OrderBookHandler
- OrderBookSnapshot
- MarketMetrics
- OrderBookMonitor
- OrderBookMode (enum: snapshot / delta)

### مسئولیت کلاس‌ها

**NobitexWebSocketClient**
- اتصال به WebSocket نوبیتکس
- ارسال Connect و Subscribe
- دریافت پیام‌ها
- مدیریت Heartbeat
- مدیریت قطع اتصال و تلاش مجدد
- نگهداری و ارسال موقعیت Recovery در حالت Delta (زیرساخت آینده)

**SubscriptionManager**
- نگهداری وضعیت مستقل هر کانال
- نگهداری epoch، offset، recoverable و positioned
- تشخیص تغییر epoch و نیاز به همگام‌سازی مجدد
- پیاده‌سازی‌شده و دارای تست؛ فعلاً فقط در مسیر Delta استفاده می‌شود

**OrderBookMode**
- تفکیک حالت‌های snapshot و delta
- حالت فعال فعلی: snapshot
- حالت delta: فقط زیرساخت، بدون پردازش کامل

**MarketDataMessageRouter**
- تشخیص کانال پیام
- استخراج نماد
- انتقال اطلاعات به MarketDataManager

**MarketDataManager**
- نگهداری Handler مستقل برای هر نماد
- مقداردهی اولیه و به‌روزرسانی OrderBook
- جلوگیری از تداخل اطلاعات نمادها

**OrderBookHandler**
- اعتبارسنجی bids و asks
- بررسی ترتیب قیمت‌ها
- کنترل داده‌های نامعتبر
- محاسبه تازگی اطلاعات
- تولید Snapshot

**MarketMetrics**
- محاسبه Spread
- محاسبه Spread Percentage
- محاسبه Imbalance

### سایر بخش‌های پیاده‌سازی‌شده

- لایه استراتژی: `StrategyInterface`، `SimpleStrategy`، `StrategyAggregator`، `StrategyRegistry`، `Signal` و `StrategyResult`
- مدیریت سیگنال: `SignalManager` و `MarketContext`
- هماهنگ‌سازی جفت‌ارزها: `SyncMarketPairs` با دستور `nobitex:smp`، جداول `pairs` و `user_pairs` و زمان‌بندی روزانه
- انتخاب جفت‌ارز کاربر: `UserPairService` و دستور `nobitex:select-pairs` با ذخیره در `user_pairs.setting` به شکل `{"pairs":[{"symbol":"BTCIRT","enabled":true}]}`. با تنظیم `NOBITEX_USER_ID`، نمادهای فعال انتخاب‌شده کاربر جایگزین `NOBITEX_MARKETS` می‌شوند. با اجرای دستور بدون نماد در ترمینال تعاملی، لیست «ارزهای من» با جست‌وجو و انتخاب چندگانه نمایش داده می‌شود و گزینه `--available` همه جفت‌ارزهای فعال را نشان می‌دهد.
- مدل‌های مربوط به جفت‌ارز و سفارش: `Pairs`، `UserPairs`، `MarketPair`، `Strategy` و `Order`

## ۴. وضعیت فعلی اتصال WebSocket

پروتکل ارتباطی نوبیتکس مبتنی بر Centrifugo است.

مواردی که عملاً مشاهده و تأیید شده‌اند:

- اتصال WebSocket برقرار می‌شود.
- Subscribe به چند کانال انجام می‌شود.
- پاسخ Subscribe شامل recoverable، epoch، offset و positioned است.
- هر کانال موقعیت مستقل دارد.
- پیام‌های OrderBook از طریق push.pub.data دریافت می‌شوند.
- اطلاعات offset در push.pub.offset قرار دارد.
- پیام دریافتی شامل bids، asks، lastTradePrice و lastUpdate است.
- داده دریافتی در نمونه‌های بررسی‌شده OrderBook کامل بوده، نه Delta.
- تنظیم delta:fossil فعال نشده است و فعلاً نباید فعال شود.
- تصمیم معماری فعلی: تنها حالت Snapshot فعال است و مسیر اصلی توسعه محسوب می‌شود.
- کد مربوط به Delta شامل SubscriptionManager و منطق recover/offset در WebSocket، زیرساخت آینده است و نباید به‌عنوان مسیر اجرایی فعلی فعال شود.
- پیاده‌سازی کامل Delta منوط به تکمیل Snapshot و افزایش ترافیک سرور است.

در فاز آینده Delta، هر کانال باید وضعیت Recovery مستقل داشته باشد. در فاز فعلی Snapshot، اعتبار داده بر اساس Snapshot کامل و lastUpdate کنترل می‌شود.

## ۵. وضعیت همگام‌سازی داده

### حالت Snapshot (فاز فعلی)

در Command فعلی:

1. اتصال WebSocket
2. Subscribe به کانال‌ها
3. دریافت Snapshot کامل به‌عنوان داده اصلی
4. معتبر اعلام شدن بازار فقط پس از رسیدن Snapshot معتبر و تازه

در حالت Snapshot، Command از REST برای دریافت اولیه OrderBook استفاده نمی‌کند؛ این موضوع در تست `NobitexOrderBookCommandTest` نیز تأیید شده است.

هنگام قطع WebSocket:

- بازارها با `suspendMarket` / `suspendAll` معلق می‌شوند و داده قبلی دیگر معتبر نیست.
- اتصال مجدداً برقرار می‌شود.
- Subscribe مجدد انجام می‌شود.
- Snapshot جدید از همان کانال دریافت می‌شود.
- Snapshot قدیمی بر اساس `lastUpdate` رد می‌شود و Snapshot جدید بازار را معتبر می‌کند.

بنابراین مسیر Snapshot پایه‌ای کار می‌کند، اما موارد باقی‌مانده در این فاز عبارت‌اند از: تعریف صریح نتیجه پردازش، اعلام readiness، تست‌های integration و آزمایش پایدار چند نماد.

### حالت Delta (زیرساخت آینده، غیرفعال)

در کد فعلی برای Delta این ترتیب وجود دارد:

1. دریافت Snapshot اولیه از REST
2. مقداردهی اولیه MarketDataManager
3. اتصال WebSocket
4. Subscribe به کانال‌ها
5. شروع دریافت پیام‌ها

این ترتیب ممکن است باعث از دست رفتن تغییرات بین دریافت REST و Subscribe شود. همچنین هنگام قطع اتصال، Recovery واقعی و دریافت Snapshot تازه در صورت شکست Recovery کامل نشده است.

این مسیر فعلاً نباید فعال شود و تکمیل آن به فاز بعدی موکول شده است.

## ۶. معماری آینده برای Delta و Recovery

> این بخش مربوط به فاز آینده Delta است. در فاز فعلی Snapshot، اولویت تکمیل همین مسیر است و پیاده‌سازی کامل Recovery/Delta فعلاً انجام نمی‌شود.

در فاز آینده Delta باید یک سازوکار مستقل برای مدیریت Subscription و همگام‌سازی اطلاعات پیاده‌سازی شود.

### SubscriptionManager

مسئولیت‌ها:

- نگهداری وضعیت مستقل هر کانال
- نگهداری epoch
- نگهداری آخرین offset پردازش‌شده
- نگهداری وضعیت recoverable
- مدیریت وضعیت Recovery
- تشخیص تغییر epoch و نیاز به همگام‌سازی مجدد

وضعیت: **پیاده‌سازی شده و دارای تست**. این کلاس فعلاً زیرساخت فاز Delta است و در مسیر Snapshot استفاده نمی‌شود.

### MarketDataSyncManager

مسئولیت‌ها:

- مدیریت همگام‌سازی اولیه REST و WebSocket
- دریافت Snapshot تازه در صورت شکست Recovery
- مدیریت پیام‌های موقت هنگام دریافت Snapshot
- تطبیق Snapshot و پیام‌های دریافتی
- اعلام آماده‌بودن هر بازار پس از همگام‌سازی

وضعیت: **پیاده‌سازی نشده**. این کلاس به فاز آینده Delta موکول شده است.

### رفتار Recovery در فاز آینده Delta

در اتصال مجدد:

1. ارسال Subscribe با recover:true و آخرین epoch و offset همان کانال
2. بررسی پاسخ Subscribe
3. اگر recovered:true بود، پردازش publicationهای بازیابی‌شده
4. اگر recovered:false بود، دریافت Snapshot تازه از REST
5. تا پایان بازیابی، داده بازار معتبر برای تولید سیگنال معاملاتی محسوب نشود.

پیام‌های داخل publications پاسخ Subscribe باید دقیقاً مانند pushهای عادی از مسیر پردازش داده عبور کنند.

### مدیریت Offset

نتیجه پردازش پیام باید مشخص باشد:

- APPLIED: پیام معتبر و اعمال‌شده؛ Offset ثبت شود.
- STALE: پیام معتبر ولی قدیمی؛ اعمال نشود، اما Offset ثبت شود.
- INVALID: پیام نامعتبر؛ Offset ثبت نشود و فرایند بازیابی فعال شود.

ثبت Offset فقط بعد از پردازش و اعتبارسنجی پیام انجام شود.

## ۷. نکات مهم درباره OrderBook

- در حالت Snapshot، پیام‌ها OrderBook کامل هستند و هر Snapshot جدید باید کل وضعیت قبلی را جایگزین کند.
- مقایسه `lastUpdate` و رد Snapshot قدیمی در `applySnapshot` پیاده‌سازی شده و دارای تست است.
- `initialize` فعلی برای داده اولیه از REST از کنترل `lastUpdate` عبور می‌کند؛ این مورد در فاز Delta/همگام‌سازی REST باید اصلاح شود.
- پیام فاقد `lastUpdate` نباید بدون کنترل ترتیب وارد OrderBook شود؛ این مورد هنوز به‌صورت کامل اعمال نشده است.
- `lastUpdate` هنگام invalidate حفظ می‌شود و همین رفتار برای جلوگیری از پذیرش داده قدیمی پس از قطع اتصال استفاده می‌شود.
- freshness و ترتیب زمانی داده دو مفهوم مستقل هستند.
- مقایسه `lastUpdate` در REST و WebSocket باید پس از تأیید یکسان بودن معنای زمانی این فیلد انجام شود.
- داده نامعتبر نباید به‌عنوان داده معتبر در اختیار استراتژی قرار گیرد.

## ۸. تصمیمات معماری قطعی

- Recovery داخل NobitexWebSocketClient به‌صورت پراکنده پیاده‌سازی نشود؛ مدیریت وضعیت کانال مستقل باشد.
- SubscriptionManager داخل MarketDataManager ادغام نشود.
- منطق دریافت REST داخل WebSocket Client قرار نگیرد.
- OrderBookHandler مسئول مدیریت اتصال و Subscription نباشد.
- پیام‌های عادی و Recovery از یک مسیر پردازش عبور کنند.
- وضعیت هر نماد مستقل باشد.
- تا زمان تکمیل همگام‌سازی، بازار برای تحلیل و تولید سیگنال معتبر محسوب نشود.
- تکمیل Snapshot به‌عنوان اولویت اول انجام شود.
- Delta فعلاً فقط زیرساخت است؛ نه فعال می‌شود و نه تکمیل می‌شود.
- انتقال به Delta منوط به تکمیل کامل Snapshot و افزایش ترافیک سرور است.
- تغییرات معماری باید با حفظ تست‌های فعلی انجام شوند.

## ۹. ترتیب ادامه توسعه

### فاز فعلی: تکمیل Snapshot

1. تعریف نتیجه پردازش پیام (APPLIED / STALE / INVALID) بدون وابستگی به Delta
2. اصلاح `MarketDataMessageRouter` و `MarketDataManager` برای انتقال نتیجه پردازش
3. اصلاح `OrderBookHandler` برای استفاده از نتیجه پردازش و کنترل کامل `lastUpdate`
4. اعلام readiness بازارها و جلوگیری از پذیرش Snapshot قدیمی پس از reconnect
5. اصلاح `NobitexOrderBook` Command و `OrderBookMonitor` بر اساس Snapshot readiness
6. نوشتن تست‌های Snapshot: قطع اتصال، Snapshot قدیمی، Snapshot نامعتبر و چند نماد
7. آزمایش اتصال پایدار با چند نماد

### فاز آینده (معوق): Delta

8. تکمیل و یکپارچه‌سازی `SubscriptionManager` و Recovery مبتنی بر offset
9. پیاده‌سازی `MarketDataSyncManager`
10. پیاده‌سازی پردازش کامل OrderBook در حالت Delta
11. اصلاح Command برای Delta و نوشتن تست‌های Recovery، تغییر epoch و شکست Recovery

این فاز فقط پس از تکمیل Snapshot و در صورت افزایش ترافیک سرور شروع خواهد شد.

## ۱۰. وضعیت فعلی پروژه و نحوه ادامه کار

- معماری کلی پروژه و کلاس‌های اصلی زیرساخت داده بررسی شده‌اند.
- `SubscriptionManager` پیاده‌سازی شده و دارای تست است؛ این کلاس زیرساخت فاز Delta محسوب می‌شود.
- بخشی از منطق Recovery و مدیریت offset/epoch در `NobitexWebSocketClient` پیاده‌سازی و تست شده است؛ این بخش نیز فعلاً در مسیر Delta قرار دارد.
- تفکیک حالت‌ها با `OrderBookMode` انجام شده و حالت فعال، `snapshot` است.
- مسیر Snapshot شامل دریافت Snapshot کامل، رد Snapshot قدیمی با `lastUpdate` و تعلیق بازار هنگام قطع اتصال پیاده‌سازی شده است.
- تست‌های unit برای OrderBook، MarketDataManager، Router، Metrics، Strategy، SubscriptionManager و WebSocket وجود دارند.
- هماهنگ‌سازی جفت‌ارزها شامل `nobitex:smp`، جداول `pairs` و `user_pairs` و زمان‌بندی روزانه اضافه شده است.
- انتخاب جفت‌ارز کاربر با `UserPairService` و دستور `nobitex:select-pairs` پیاده‌سازی و تست شده است؛ انتخاب‌ها با فعال/غیرفعال بودن هر جفت در `user_pairs.setting` ذخیره می‌شوند و در صورت تنظیم `NOBITEX_USER_ID` در ساخت `MarketDataManager` اعمال می‌شوند. حالت تعاملی با عنوان «ارزهای من»، جست‌وجو و انتخاب چندگانه پشتیبانی می‌کند.
- `MarketDataSyncManager` هنوز پیاده‌سازی نشده و به فاز Delta موکول شده است.
- `OrderBookHandler` در حالت Delta هنوز پیاده‌سازی نشده و در صورت فعال‌سازی خطا می‌دهد؛ `MarketDataMessageRouter` و `MarketDataManager` نیز هنوز نتیجه پردازش ساختاریافته (APPLIED / STALE / INVALID) برنمی‌گردانند.
- مشکل اصلی فاز فعلی، تکمیل Snapshot از نظر نتیجه پردازش، readiness، تست integration و آزمایش چند نماد است.
- پیاده‌سازی کامل Delta، Recovery و `MarketDataSyncManager` به فاز بعدی و پس از تکمیل Snapshot یا افزایش ترافیک سرور موکول شده است.

### دستورالعمل ادامه پروژه

قبل از هر تغییر کد، ابتدا این سند و وضعیت ثبت‌شده پروژه مبنا قرار گیرد.

از بررسی مجدد فایل‌هایی که قبلاً بررسی شده‌اند خودداری شود، مگر اینکه نسخه آن‌ها تغییر کرده یا برای تصمیم مشخصی واقعاً نیاز به بررسی باشد.

دستیار باید نقش معمار و مدیر فنی پروژه را بر عهده بگیرد، تصمیم‌های معماری را یکپارچه کند و از درخواست مکرر فایل‌ها، تغییرات پراکنده و بازنویسی غیرضروری جلوگیری کند.

تغییرات باید مرحله‌بندی‌شده، همراه با تست و با حفظ سازگاری بخش‌های موجود انجام شوند.

هدف، پیشرفت واقعی پروژه است؛ نه تکرار بررسی‌ها و تولید مداوم طرح‌های جدید.



# قرارداد ارتباطی WebSocket و SubscriptionManager

## UML Sequence Diagram

> دیاگرام زیر مربوط به فاز آینده Delta است؛ فاز فعلی بر اساس Snapshot کار می‌کند و این جریان هنوز فعال نیست.

```mermaid
sequenceDiagram
    autonumber

    participant WS as NobitexWebSocketClient
    participant SM as SubscriptionManager
    participant Router as MarketDataMessageRouter
    participant MDM as MarketDataManager
    participant OBH as OrderBookHandler
    participant Sync as MarketDataSyncManager

    WS->>SM: getRecoveryPosition(channel)
    SM-->>WS: epoch, offset یا null

    WS->>WS: ساخت درخواست Subscribe

    alt موقعیت قبلی معتبر است
        WS->>WS: ارسال recover=true + epoch + offset
    else موقعیت قبلی وجود ندارد
        WS->>WS: ارسال Subscribe بدون Recovery
    end

    WS->>WS: دریافت Subscribe Reply

    WS->>SM: ثبت وضعیت جدید Subscription
    Note over WS,SM: epoch, offset, recoverable, positioned, recovered

    alt Recovery موفق است
        WS->>Router: ارسال publications بازیابی‌شده
    else Recovery ناموفق است
        WS->>SM: invalidate(channel)
        WS->>Sync: درخواست همگام‌سازی مجدد
        Sync->>Sync: دریافت REST Snapshot
    end

    loop دریافت Publicationهای عادی
        WS->>Router: route(message)
        Router->>MDM: handle(symbol, data)
        MDM->>OBH: پردازش OrderBook
        OBH-->>MDM: نتیجه پردازش

        alt APPLIED یا STALE
            Router-->>WS: نتیجه + offset
            WS->>SM: updateOffset(channel, offset)
        else INVALID
            Router-->>WS: نتیجه INVALID
            WS->>SM: invalidate(channel)
            WS->>Sync: درخواست همگام‌سازی مجدد
        end
    end

    Note over WS,SM: هنگام قطع اتصال، موقعیت معتبر قبلی حفظ می‌شود.
```


</div>
