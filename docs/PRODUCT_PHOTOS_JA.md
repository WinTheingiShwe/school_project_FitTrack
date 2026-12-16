# 商品CSVと写真表示（2026-11-19）

## 追加したもの

- `data/catalog/lawson.csv`: 公式商品ページで確認した87件。全件写真URLあり。
- `data/catalog/seven_eleven.csv`: 公式商品ページで確認した65件。全件写真URLあり。
- `data/catalog/familymart_photo_matches.csv`: 初回照合した5件の写真更新用。
- `data/catalog/familymart.csv`: 写真・栄養値を同じ公式ページで確認した31件。
- 商品カードに写真、公式商品情報へのリンク、表示単位・販売地域などの注記を追加。
- 写真なし・取得失敗時は `Photo unavailable`。公式ホストのHTTPS URLのみ表示。

これは全国全商品の一覧ではなく、カテゴリごとに最大20件を採取したスナップショット。
LAWSONはおにぎり・弁当・サンドイッチ・サラダ・揚げ物、セブンイレブンは
おにぎり・弁当・サンドイッチ・サラダを収録。地域・発売日・仕様により異なる。
CSVのsource_urlが各行の出典、image_urlが公式画像URL、retrieved_atが取得日。
画像ファイルそのものは配布していない。画像URLは変更・削除される場合がある。
値の未掲載は空欄とし、0と区別。栄養値は各商品の掲載単位で、包装表示も確認する。

FamilyMartは初回、既存320件のうち5件の写真だけを照合した。その後、ユーザーの希望により
写真と栄養値を同じ公式ページで確認できた31件を取り込み、28件追加・3件更新した。
現在348件中33件が写真付き、600 kcal以下の写真付きは32件。
既存の315件の写真なし商品と、過去の食事記録は保持している。
写真更新専用CSVのretrieved_atは空欄、公式商品CSVは2026-11-19。
公式データの栄養値・価格更新は商品カタログのみ。過去に登録した食事の数値は書き換えない。

FamilyMartは公式の商品ページURLと写真URLがある商品のみ検索一覧に表示する。
写真フィルターのチェック項目は表示しない。写真なしの元データと既存の食事記録は削除しない。
LAWSON・7-Elevenも同じ表示ルールに統一し、「Photos available only」は3店舗とも削除した。
いずれも上限以下でカロリーの高い順に並ぶ。
全商品を網羅した一覧ではなく、各カテゴリの先頭最大30件を調査し、写真・数値が揃う商品を
最大15件収録した。栄養表なし・複数地域の栄養表など、値を一意に確認できない商品は除外。

## 再取り込み

```powershell
php scripts/import_products.php data/catalog/lawson.csv LAWSON
php scripts/import_products.php data/catalog/lawson.csv LAWSON --apply
php scripts/import_products.php data/catalog/seven_eleven.csv 7-Eleven --apply
php scripts/import_products.php data/catalog/familymart_photo_matches.csv FamilyMart --apply --images-only
php scripts/import_products.php data/catalog/familymart.csv FamilyMart --apply
```

初期状態は検証のみ。`--apply`時に003_product_media.sqlの追加マイグレーションを
トランザクション内で適用する。既存商品・食事記録を削除しない。
同一店舗・同一source_urlの再取り込みは既存IDを保って更新する。
出典未設定の同名商品が1件だけあれば紐づける。複数ならエラーにしてロールバック。
同名でも異なる公式URLがあれば別商品として保存する。
FamilyMartの写真更新用CSVは `--images-only` を指定すること。

## 検証

- 一時PostgreSQLスキーマを用いたHTTPチェック381件成功（実CSVプレビューを含む）。
- 500 kcalちょうどを含み、500.01 kcalを除外。LAWSON82件・セブンイレブン53件。
- 再取り込みで重複しないこと、地域別の同名商品を保持、画像更新で栄養値や食事記録との関連を保持。
- 不正URL・HTMLのエスケープ、UTF-8 BOM、未入力/0、不正数値を検証。
- ヘッドレスEdgeで3店舗の先頭商品の実画像読み込みを確認。
- 1440pxと390px幅で表示を確認。390pxで横はみ出しなし。画像取得失敗時の代替表示を確認。

## 取得対象

- https://www.lawson.co.jp/recommend/original/rice/
- https://www.lawson.co.jp/recommend/original/bento/
- https://www.lawson.co.jp/recommend/original/sandwich/
- https://www.lawson.co.jp/recommend/original/salad/
- https://www.lawson.co.jp/recommend/original/fry/
- https://www.sej.co.jp/products/a/onigiri/
- https://www.sej.co.jp/products/a/bento/
- https://www.sej.co.jp/products/a/sandwich/
- https://www.sej.co.jp/products/a/salad/
- https://www.family.co.jp/goods/friedfoods.html ほかカテゴリページ（写真照合のみ）

既存FamilyMartデータの元の取得元・条件と、カタログの自動更新は今後の課題。


## FamilyMart追加後の検証

- HTTPチェック390件成功（公式CSVプレビューを含む）。
- 写真のみの条件、空の結果、不正なクエリ、チェック状態の保持を検証。
- 600 kcal上限・上限に近い順・全カードに写真URLがあることをブラウザで検証。
- EdgeのPC/390px幅で表示を確認。実画像読み込みと失敗時の代替表示を確認。
- ローカルDBへ反映済み。GitHubへのpushは未実施。

## 現行仕様の確認（2026-11-19）

- HTTPチェック445件成功（通常実行）。
- FamilyMartは画像URLと出典URLの両方を公式ホストで検証する。
- 旧with_photo=0/1のURLでも同じ写真付き商品一覧となり、チェック項目は表示しない。
- 栄養値・ユーザー分離・CSRF・既存食事記録との関連の回帰チェックを含む。
- 公式画像の公開停止や通信失敗時は代替表示になる。全商品の常時配信を保証するものではない。

## タンパク質での検索（2026-12-16）

3店舗の商品名欄をタンパク質の最低量（g）に変更した。最低量だけ、カロリー上限だけ、または両方で検索できる。
最低量と同じ値も含め、タンパク質の多い順に表示する。同量なら低カロリー順。タンパク質が不明な商品は、最低量を指定した場合に除外する。

## 旧仕様の商品名検索（2026-11-19）

- 3店舗に任意の商品名検索を追加。カロリー上限とのAND条件で部分一致検索。
- 英字の大小は区別せず、%や_はワイルドカードにせず文字として扱う。
- 最大100文字。不正な配列や長すぎる入力ではエラーを表示し、全件表示しない。
- Clear searchは店舗・カロリー上限・写真条件を保持して商品名だけ解除。
- HTTPチェック609件成功（実CSVプレビューを含む）。1440・390・320pxで送信条件と横はみ出しなしを確認。

## 3店舗の写真表示統一

2026-11-19: 全店舗で公式画像URLと公式出典URLがある商品のみ表示する。
旧with_photo=0/1/配列形式は表示条件に影響しない。商品テーブルや過去の食事記録は削除しない。
HTTPチェック663件成功（実CSVプレビューを含む）。
