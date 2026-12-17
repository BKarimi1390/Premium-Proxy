<?php
function strings(string $lang):array {
    $col=array_search($lang,array_keys(LANGS),true);
    $lines=<<<'LABELS'
home|خانه|Home|Главная|首页
proxies|پروکسی‌ها|Proxies|Прокси|代理
guide|راهنمای اتصال|How to connect|Как подключиться|连接指南
faq|سوالات متداول|FAQ|Вопросы|常见问题
pauseMotion|توقف انیمیشن‌ها|Pause animations|Остановить анимацию|暂停动画
playMotion|پخش انیمیشن‌ها|Play animations|Включить анимацию|播放动画
theme|تغییر پوسته|Switch theme|Сменить тему|切换主题
saved|ذخیره‌شده‌ها|Saved|Избранное|已收藏
save|ذخیره پروکسی|Save proxy|Сохранить прокси|收藏代理
online|فهرست به‌روز است|Catalog up to date|Список обновлён|列表已更新
setup|دریافت خودکار فهرست شروع می‌شود. اولین پروکسی‌ها به‌زودی نمایش داده می‌شوند.|The first proxies will appear as the automatic download starts.|Первые прокси появятся после начала автоматической загрузки.|自动下载开始后将显示首批代理。
savedData|آخرین فهرست ذخیره‌شده|Last saved list|Сохранённый список|已保存的列表
received|پروکسی دریافت شد|proxies received|прокси получено|个代理已接收
cached|فهرست در ۳۰ ثانیهٔ گذشته به‌روز شده است.|Updated in the last 30 seconds.|Обновлено за последние 30 секунд.|列表已在最近 30 秒内更新。
snapshot|فهرست همراه سایت|Bundled list|Начальный список|初始列表
localSnapshot|فهرست ذخیره‌شده|Saved list|Сохранённый список|已存列表
directSync|دریافت مستقیم|Direct sync|Прямая загрузка|直接同步
mirrorSync|دریافت از گیت‌هاب|GitHub sync|Через GitHub|GitHub 同步
waiting|دریافت متوقف شد. تلاش دوباره به‌صورت خودکار انجام می‌شود.|Download paused. Retrying automatically.|Загрузка приостановлена. Повторим автоматически.|下载已暂停，将自动重试。
cron|دریافت از منبع با زمان‌بندی سرور انجام می‌شود.|Source sync is scheduled on the server.|Синхронизация запланирована на сервере.|服务器已配置定时同步。
standby|حالت پشتیبان فعال است. فهرست در مرورگر نمایش داده می‌شود.|Backup mode. The browser is displaying the list.|Резервный режим. Список открыт в браузере.|已启用备用模式，正在浏览器中显示列表。
starter|فهرست اولیهٔ نصب نمایش داده می‌شود. دریافت فهرست تازه خودکار است.|Showing the bundled list while waiting for the first sync.|Показан стартовый список до первого обновления.|正在显示初始列表，等待首次同步。
storage|ذخیرهٔ فهرست ممکن نیست. مدیر سایت دسترسی نوشتن پوشهٔ data و فضای هاست را بررسی کند.|Cannot save updates. Check data folder permissions and disk space.|Проверьте права на запись в data и свободное место.|请检查 data 目录的写入权限和磁盘空间。
disabled|دسترسی HTTPS در PHP غیرفعال است. فهرست ذخیره‌شده نمایش داده می‌شود.|PHP HTTPS access is disabled. Showing saved data.|HTTPS в PHP отключён. Показан сохранённый список.|PHP 的 HTTPS 已禁用，显示已存列表。
sourceError|ارتباط هاست با منبع برقرار نشد. آخرین فهرست موجود حفظ شده و دریافت دوباره امتحان می‌شود.|Source unavailable. Keeping the last list and retrying automatically.|Источник недоступен. Список сохранён, повторим позже.|暂时无法访问来源，保留上次列表，稍后重试。
offline|فهرست در دسترس نیست|Catalog unavailable|Список недоступен|列表不可用
line1|پروکسی تلگرام|Telegram proxies|Прокси Telegram|Telegram 代理
line2|پرسرعت و رایگان|Fast and free|Быстро и бесплатно|快速且免费
intro|با یک کلیک به تلگرام وصل شوید. پروکسی‌های MTProto با نمایش پینگ از ایران، بدون نیاز به ثبت‌نام.|Connect to Telegram in one tap. Browse MTProto proxies with ping times from Iran. No sign-up needed.|Подключайтесь к Telegram в одно касание. MTProto-прокси с данными о задержке из Ирана без регистрации.|一键连接 Telegram。查看来自伊朗的 MTProto 代理延迟数据，无需注册。
quick|اتصال به سریع‌ترین|Quick connect|Быстрый старт|快速连接
list|لیست پروکسی‌ها|Proxy list|Список прокси|代理列表
total|تعداد پروکسی‌ها|Total proxies|Всего прокси|代理总数
nations|کشورهای تحت پوشش|Countries|Страны|覆盖国家
ping|کمترین پینگ|Lowest ping|Мин. пинг|最低延迟
updated|آخرین به‌روزرسانی|Last updated|Обновлено|上次更新
refresh|به‌روزرسانی|Refresh|Обновить|刷新
all|همه|All|Все|全部
android|اندروید|Android|Android|安卓
ios|آی‌اواس|iOS|iOS|iOS
desktop|دسکتاپ|Desktop|Компьютер|桌面端
chooseCountry|انتخاب کشور|Select country|Выбор страны|选择国家
countrySearch|جست‌وجوی نام یا کد کشور|Search by name or country code|Название или код страны|搜索国家名称或代码
noCountry|کشوری با این نام پیدا نشد.|No matching countries.|Страны не найдены.|未找到匹配的国家。
locationNote|موقعیت‌ها بر اساس اطلاعات منبع یا IP سرور تخمین زده می‌شوند.|Locations are estimated from source information or server IPs.|Страны определены по данным источника или IP-адресу сервера.|位置根据来源数据或服务器 IP 地址估算。
sourceLocation|کشور اعلام‌شده توسط منبع|Country reported by the provider|Страна указана источником|来源提供的国家
ipLocation|کشور تخمینی بر اساس IP|Estimated from the IP address|Оценка по IP-адресу|根据 IP 估算
dnsLocation|کشور تخمینی از آخرین IP دامنه|Estimated from the domain’s last known IP|Оценка по последнему IP домена|根据域名最近的 IP 估算
country|همه کشورها|All countries|Все страны|所有国家
recommended|پیشنهادی|Recommended|Рекомендуемые|推荐
likes|محبوب‌ترین|Most liked|Популярные|最受欢迎
connect|اتصال به تلگرام|Connect to Telegram|Открыть Telegram|连接 Telegram
copy|کپی لینک|Copy link|Копировать ссылку|复制链接
copied|لینک کپی شد|Link copied|Ссылка скопирована|已复制链接
added|پروکسی ذخیره شد|Proxy saved|Прокси сохранён|已收藏
removed|از ذخیره‌شده‌ها حذف شد|Removed from saved|Удалено из избранного|已取消收藏
limit|حداکثر ۲۰۰ پروکسی ذخیره می‌شود.|You can save up to 200 proxies.|Можно сохранить до 200 прокси.|最多可收藏 200 个代理。
more|نمایش پروکسی‌های بیشتر|Load more proxies|Показать ещё|加载更多
empty|با این فیلترها پروکسی پیدا نشد.|No proxies match these filters.|По этим фильтрам ничего не найдено.|没有符合条件的代理。
none|برای ذخیره، روی نشانک کنار پروکسی بزنید.|Tap the bookmark on a proxy to save it.|Нажмите на закладку, чтобы сохранить прокси.|点击书签图标收藏代理。
reset|نمایش همه پروکسی‌ها|Show all proxies|Показать все прокси|显示全部
unknown|موقعیت نامشخص|Unknown location|Страна неизвестна|位置未知
detail|جزئیات پروکسی|Proxy details|О прокси|代理详情
latency|پینگ ثبت‌شده|Recorded ping|Задержка при проверке|记录的延迟
local|نظر شما روی همین مرورگر ذخیره می‌شود.|Your rating stays in this browser.|Оценка хранится в этом браузере.|评价只保存在此浏览器。
up|پسندیدم|Like|Нравится|赞
down|نپسندیدم|Dislike|Не нравится|踩
close|بستن|Close|Закрыть|关闭
refreshed|فهرست از سرور دریافت شد.|List loaded from server.|Список загружен с сервера.|已从服务器获取列表。
failed|دریافت فهرست ممکن نشد. دوباره تلاش کنید.|Could not load the list. Try again.|Не удалось загрузить список. Повторите попытку.|无法加载列表，请重试。
old|منبع در دسترس نیست. آخرین فهرست ذخیره‌شده نمایش داده می‌شود.|Source unavailable. Showing the saved list.|Источник недоступен. Показан сохранённый список.|来源不可用，正在显示已保存的列表。
syncing|در حال دریافت فهرست جدید…|Syncing the catalog…|Загрузка списка…|正在同步列表…
limited|منبع موقتاً درخواست‌ها را محدود کرده است. کمی بعد دوباره تلاش کنید.|Source temporarily rate limited. Try again later.|Источник временно ограничил запросы. Повторите позже.|数据源暂时限制了请求，请稍后重试。
busy|همگام‌سازی در حال اجراست. کمی بعد دوباره بررسی کنید.|Sync in progress. Check again shortly.|Синхронизация идёт. Проверьте позже.|正在同步，请稍后查看。
step1|انتخاب پروکسی|Choose a proxy|Выберите прокси|选择代理
hint1|دستگاهتان را انتخاب کنید و پروکسی با پینگ کمتر را امتحان کنید.|Select your device and try a proxy with a lower ping.|Выберите устройство и прокси с низким пингом.|选择你的设备，尝试延迟较低的代理。
step2|باز کردن تلگرام|Open Telegram|Откройте Telegram|打开 Telegram
hint2|روی «اتصال به تلگرام» بزنید و به مرورگر اجازه دهید تلگرام را باز کند.|Tap the connect button and allow your browser to open Telegram.|Нажмите кнопку подключения и разрешите браузеру открыть Telegram.|点击连接按钮，并允许浏览器打开 Telegram。
step3|تأیید اتصال|Confirm the connection|Подтвердите|确认连接
hint3|در تلگرام گزینهٔ «اتصال پروکسی» یا Connect Proxy را بزنید.|Select Connect Proxy inside Telegram.|В Telegram выберите «Подключить прокси».|在 Telegram 中选择连接代理。
q1|عدد پینگ چه چیزی را نشان می‌دهد؟|What do the ping numbers mean?|Что означает пинг?|延迟表示什么？
a1|پینگ، زمان رفت‌وبرگشت داده به میلی‌ثانیه است. روی هر کارت آخرین عدد گزارش‌شده از ایران را می‌بینید. سرعت واقعی به شبکهٔ شما بستگی دارد. بخش جزئیات اعداد روسیه و چین را هم نشان می‌دهد.|Ping is a round-trip time in milliseconds. Cards show the latest value reported from Iran. Your network may differ. Details include Russia and China.|Пинг — время отклика в миллисекундах. На карточке указаны последние данные из Ирана, в деталях — из России и Китая. У вас результат может отличаться.|延迟表示往返时间，单位为毫秒。卡片显示最近从伊朗报告的数据，详情包含俄罗斯和中国。实际情况取决于你的网络。
q2|اگر تلگرام باز نشد چه کار کنم؟|What if Telegram doesn’t open?|Что делать, если Telegram не открывается?|无法打开 Telegram 怎么办？
a2|لینک را با دکمهٔ کپی بردارید و در پیام‌های ذخیره‌شدهٔ تلگرام بفرستید. روی لینک بزنید. اگر پروکسی پاسخ نداد، مورد دیگری را امتحان کنید.|Copy the link, send it to Saved Messages in Telegram and tap it. If the proxy is unavailable, try another one.|Скопируйте ссылку в «Избранное» Telegram и откройте её. Если прокси не отвечает, попробуйте другой.|复制链接，发送到 Telegram 收藏夹并点击。如果代理无响应，请尝试其他代理。
q3|آیا استفاده از این پروکسی‌ها امن است؟|Are public proxies safe?|Безопасны ли публичные прокси?|公共代理安全吗？
a3|این سرورها را اشخاص ثالث اداره می‌کنند و ممکن است نشانی IP و زمان اتصال شما را ببینند. فقط به سروری که به آن اعتماد دارید متصل شوید. برای اتصال نیازی به رمز یا کد ورود نیست.|Third parties operate these servers and may see your IP address and connection times. Only use servers you trust. Connecting requires no login code or password.|Сторонние операторы могут видеть IP-адрес и время подключения. Выбирайте доверенные серверы. Для подключения не нужен код входа или пароль.|第三方运营者可能看到你的 IP 地址和连接时间。请仅使用可信服务器。连接代理无需登录码或密码。
q4|فهرست چطور به‌روز می‌شود؟|How is the list updated?|Как обновляется список?|列表如何更新？
a4|فهرست و پینگ‌ها از منبع عمومی ProxyBolt دریافت می‌شوند. زمان آخرین دریافت موفق بالای فهرست است. ممکن است وضعیت سرور از آن زمان تغییر کرده باشد.|The list and ping values come from ProxyBolt. The last successful sync appears above the list. Availability can change between updates.|Список и пинг предоставляет ProxyBolt. Время последней синхронизации указано над списком. Доступность может измениться.|列表和延迟数据来自 ProxyBolt。上方显示最近成功同步时间。服务器状态随时可能变化。
credit|ساخته‌شده با ♥ توسط بنیامین کریمی|Made with ♥ by Benyamin Karimi|Сделано с ♥ Беньямином Карими|由 Benyamin Karimi 用 ♥ 制作
LABELS;
    $out=[];
    foreach(explode("\n",$lines) as $line) {
        $parts=explode('|',$line);
        $out[$parts[0]]=$parts[$col+1];
    }
    return $out;
}
