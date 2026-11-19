# 商品CSVと写真表示（2026-11-19）

## 追加したもの

- `data/catalog/lawson.csv`: 公式商品ページで確認した87件。全件写真URLあり。
- `data/catalog/seven_eleven.csv`: 公式商品ページで確認した65件。全件写真URLあり。
- `data/catalog/familymart_photo_matches.csv`: 既存CSVと名称が一致した5件の写真更新用。
- 商品カードに写真、公式商品情報へのリンク、表示単位・販売地域などの注記を追加。
- 写真なし・取得失敗時は `Photo unavailable`。公式ホストのHTTPS URLのみ表示。

これは全国全商品の一覧ではなく、カテゴリごとに最大20件を採取したスナップショット。
LAWSONはおにぎり・弁当・サンドイッチ・サラダ・揚げ物、セブンイレブンは
おにぎり・弁当・サンドイッチ・サラダを収録。地域・発売日・仕様により異なる。
CSVのsource_urlが各行の出典、image_urlが公式画像URL、retrieved_atが取得日。
画像ファイルそのものは配布していない。画像URLは変更・削除される場合がある。
値の未掲載は空欄とし、0と区別。栄養値は各商品の掲載単位で、包装表示も確認する。

FamilyMartは既存320件の栄養値と価格を変更せず、完全に名前が一致した5件の画像と
出典URLだけを更新する。既存CSVには同名・異なる栄養値の行があり、勝手に統合しない。
写真未一致の315件は代替表示。FamilyMartのretrieved_atは空欄で、栄養値を再取得した意味を持たせない。

## 再取り込み

```powershell
php scripts/import_products.php data/catalog/lawson.csv LAWSON
php scripts/import_products.php data/catalog/lawson.csv LAWSON --apply
php scripts/import_products.php data/catalog/seven_eleven.csv 7-Eleven --apply
php scripts/import_products.php data/catalog/familymart_photo_matches.csv FamilyMart --apply --images-only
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
