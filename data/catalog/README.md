# 商品CSVの使い分け

正式なカタログ入力は `familymart.csv`（31件）、`lawson.csv`（87件）、
`seven_eleven.csv`（65件）。件数は2026-12-01のローカル検証時点。
保存済みスナップショットであり、現在の販売状況を保証するものではない。

FamilyMartの旧名 `familymart_official.csv` は `familymart.csv` に統一した。
`familymart_photo_matches.csv` は初回の5商品の画像更新用で、全件カタログではない。

プロジェクト直下の `combined.csv` は取得元・取得日・1食分の定義が未整理の元データ。
元ファイルは保管し、正式カタログの取り込みや公開には使用しない。
出典付きデータと混ぜない。公開する変更に含めない方針は開発ロードマップを参照。

検証のみ（DBへの書き込みなし）：

```powershell
php scripts/import_products.php data/catalog/familymart.csv FamilyMart
php scripts/import_products.php data/catalog/lawson.csv LAWSON
php scripts/import_products.php data/catalog/seven_eleven.csv 7-Eleven
```

取り込み方法と出典の詳細は [商品写真の開発記録](../../docs/PRODUCT_PHOTOS_JA.md)。
新規DBは `database/schema.sql` に続いて001～003のマイグレーションを適用する。
ローカルのschema.sqlにも同じテーブル定義があるが、マイグレーションは既存テーブルを保持し、
インデックスと商品画像の列を追加するため省略しない。
