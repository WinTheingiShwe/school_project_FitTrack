# FitTrack 分析デモと発表メモ

確認日：2026-12-01。以下はすべて架空データを使用した説明。

## まずレポートを開く

プロジェクト内の `analysis/output/report/index.html` をEdge等で開く。
生成し直す場合はプロジェクトのフォルダで次を実行する。

```powershell
analysis/.venv/Scripts/python.exe analysis/build_report.py --weight analysis/sample_weight.csv --training analysis/sample_training.csv --nutrition analysis/sample_nutrition.csv --demo
```

Python環境の準備は [分析README](../analysis/README.md) を参照。
出力はHTML・グラフPNG3枚・集計CSV3個。outputはGit対象外。
PHPの画面とは独立したレポートで、再生成するまでデータは更新されない。

## 3分で説明する

1. **目的（30秒）**：「体重・運動・食事の記録を、振り返って理解できる形にするアプリです。
   PHPとPostgreSQLで記録を管理し、PythonでCSVを集計します。」
2. **体重（45秒）**：「測定値と7暦日の移動平均を比べます。サンプルでは70.0kgから69.4kgへ
   0.6kg変化しています。測っていない日を0kgにせず、平均は期間内に2件以上あるときに表示します。」
3. **運動（45秒）**：「9月は登録3回ですが、運動日は2日です。時間が分かるのは3回中2回で、
   入力済みの合計は40分です。11月の時間は未入力なので、0分と断定しません。」
4. **食事（45秒）**：「11月2日はタンパク質の入力率が50%なので合計は不明です。
   11月3日は食品の記録なし、11月4日は0が入力された日です。この3つを区別します。」
5. **設計理由（15秒）**：「未入力を0にすると平均や合計を過小評価するため、欠損と入力率を
   表示しています。この結果だけで運動・食事と体重の因果関係は断定しません。」

説明に使うグラフは `analysis/output/report/weight.png`、`training.png`、`nutrition.png`。
PNGは直接スライドに挿入できる。ブラウザのスクリーンショットは今回取得していない。

## CSV出力からレポートまでの再現

ローカルDBと接続設定が必要。テストは使い捨てスキーマ内の架空アカウントを使用する。

```powershell
New-Item -ItemType Directory -Force analysis/output/export-check
$env:FITTRACK_EXPORT_TEST_OUTPUT = (Resolve-Path analysis/output/export-check).Path
php tests/auth_http_test.php
Remove-Item Env:FITTRACK_EXPORT_TEST_OUTPUT
analysis/.venv/Scripts/python.exe analysis/check_export_pipeline.py analysis/output/export-check
analysis/.venv/Scripts/python.exe analysis/build_report.py --weight analysis/output/export-check/fittrack-weight-2005-02.csv --training analysis/output/export-check/fittrack-training-2005-02.csv --nutrition analysis/output/export-check/fittrack-nutrition-2005-02.csv --output analysis/output/export-report --demo
```

テスト成功の表示を確認してから次へ進む。HTTP出力を使ったレポートは
`analysis/output/export-report/index.html`。2005年2月の境界値確認用データであり、
見やすい発表デモには前述のsample CSVを使う。
Web履歴画面のCSVボタンは削除済み。本人のCSV取得方法は分析READMEのローカルURLを参照。

## 今回の確認結果

| 確認対象 | 結果 |
| --- | --- |
| 商品CSVの形式検証 | FamilyMart 31件、LAWSON 87件、7-Eleven 65件、計183件成功 |
| DBセットアップ | 現在のschema.sqlと001～003、マイグレーション再実行も成功。一時スキーマでロールバック |
| HTTP | 847チェック成功。認証・ユーザー分離・CSV出力など |
| CSV → Python | 3種類とも成功。日本語・改行・空欄・0を確認 |
| Python | 14テスト成功。0だけの栄養データの描画回帰テストを追加 |
| PHP分析計算 | dashboard_analytics_test.php成功 |
| レポート生成 | サンプル・HTTP出力CSVの両方で成功 |
| PNG表示 | サンプルの3グラフとHTTP出力の栄養グラフを確認 |
| HTMLの静的確認 | 両レポートの項目リンク、画像3枚、集計表3個、CSV保存リンク3個とCSV列数を確認 |
| HTMLの実ブラウザ確認 | ユーザーによるファイル表示は完了。自動操作では、開いた後もfile URLの読み取りが制限され、表の開閉・保存操作・画面撮影は未確認 |

通常のDB記録は変更していない。保存済み商品の現在の販売情報の再調査は行っていない。
商品データの扱いは [カタログREADME](../data/catalog/README.md) を参照。

## 残る画面確認

### PHP Dashboardの確認（2026-12-01）

Pythonレポートとは別のPHP Dashboardについて、ユーザー提供のPC画面で
体重66.0kg、運動1日・65分、登録食品226kcal・タンパク質4.2gの表示を確認した。
日数の単数表記と、今月の途中経過を前月全体と比較している説明を修正。
修正後のPHP構文、分析計算、HTTPチェック847件に成功した。
幅400pxのユーザー提供画面でカード・年月選択が収まることと単数表記の反映を確認。
メニューの開閉と下部グラフの表示はユーザーが操作して確認済み。
これはブラウザの幅400pxでの確認であり、実機や他の幅での確認ではない。

### Pythonレポートに残る確認

レポートはユーザーがブラウザで開いた。体重・運動・食事への移動、集計表の開閉、集計CSV保存の操作確認は残っている。
スマホ幅でも文字と表が読めるか確認し、架空データの画面を撮影する。
今回完了したデータ・PNG検証と、この未完了の操作確認は区別する。
