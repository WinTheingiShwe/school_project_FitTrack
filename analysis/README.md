# Pythonで体重を分析する

PHPで記録したデータを、Pythonで集計してMatplotlibでグラフにする第一段階。
Web画面のChart.jsはまだ置き換えていない。まず独立した分析として計算を学ぶ。

## 実行

Pythonをインストールした環境で、プロジェクトのフォルダから実行する。

```powershell
python -m venv analysis/.venv
analysis/.venv/Scripts/python.exe -m pip install -r analysis/requirements.txt
analysis/.venv/Scripts/python.exe analysis/weight_analysis.py analysis/sample_weight.csv
analysis/.venv/Scripts/python.exe -m unittest discover -s analysis -p "test_*.py"
```

`sample_weight.csv`は説明用の架空データ。実際の利用者の記録ではない。
実データは`analysis/private/`に置き、サンプルCSVのパスをそのファイルに変更する。
入力は1人分のみ、列名は`Date,Weight (kg)`。日付はYYYY-MM-DD、1日1件。
ローカル版のCSV出力エンドポイントの列名に対応している（履歴画面にボタンはない）。
複数ユーザーの混在を判別する列はないため、本人分だけのCSVを使用する。
空データ、不正日付、同じ日の重複、空欄や1～300kg外の体重はエラーにする。

## コードの読み方

1. `pd.read_csv`：CSVを表として読み込む。
2. `pd.to_datetime`と`pd.to_numeric`：日付と数値を確認する。
3. `sort_index`：古い日付から並べる。
4. `reindex`：測っていない日にも行を作る。体重はNaN（欠損値）のまま。
5. `rolling(7, min_periods=2).mean()`：当日と直前6日間にある測定値の平均。
6. `save_chart`：測定値と移動平均をPNGに描く。

7回分の測定平均ではなく、7暦日内の平均。月をまたぐ測定も含む。
たとえば10月31日70kg、11月1日72kgなら、11月1日の平均は71kg。
記録のない日を0kgとして割り算に入れない。期間内に1回しか測定していなければ平均は表示しない。
測定がない当日も、直前6日間に2件以上あれば平均線だけは表示される。

## 出力と説明

`analysis/output/weight_daily.csv`に日別体重・期間内測定数・7日移動平均、
`analysis/output/weight_trend.png`にグラフを保存する。
privateとoutputはGitの対象外。個人データや出力画像を公開しない。

サンプルは16暦日のうち8日に記録があり、最初70.0kgから最後69.4kgへの差は−0.6kg。
これは記録上の変化で、運動や食事が原因だと判断する分析ではない。
グラフの縦軸はデータ範囲に合わせて自動調整されるため、目盛りも読んで変化の大きさを判断する。
日本語フォント設定なしでも動くよう、グラフのラベルは英語にしている。

面接では「日々の変動と長めの傾向を比べるため、7日移動平均を計算した。
未測定日は0で補わず、測定数も出してデータ量が分かるようにした」と説明できる。

次は実データをローカルで分析し、結果の読み方を確認してからWeb画面への表示方法を決める。

## Pythonで運動記録を分析する

体重と同じ環境で、次を実行する。

```powershell
analysis/.venv/Scripts/python.exe analysis/training_analysis.py analysis/sample_training.csv
```

このサンプルも架空データ。1人分のCSVで、列名は`Date,Training,Duration (minutes)`。
同じ日に複数の運動を記録できる。時間は空欄または0～1440の整数（分）。
時間の空欄は不明、0は記録された0分として区別する。文字列や負数はエラーにする。

### 計算方法

`groupby('month')`で同じ月の行をまとめ、次の値を出す。

| 出力列 | 意味 | pandasの処理 |
| --- | --- | --- |
| sessions | 運動の登録回数 | size |
| training_days | 運動を記録した異なる日付の数 | nunique |
| timed_sessions | 時間が入力された件数 | count |
| recorded_minutes | 入力済み時間の合計 | sum(min_count=1) |
| average_known_minutes | 入力済み時間だけの平均 | mean |
| duration_coverage_percent | 時間入力件数 ÷ 登録回数 × 100 | 割り算 |

例：同じ日に30分と10分、別の日に時間未入力で1回登録した場合、
登録3回・運動2日・記録済み40分・平均20分・時間入力率66.7%となる。
平均を40÷3にしない。時間が不明な1回は平均の分母にも入れない。
40分も実際の全運動時間とは限らないので「記録済み時間」と表示する。

### グラフと注意点

`analysis/output/training_monthly.csv`と`training_trend.png`を生成する。
上のグラフは登録回数と日数、下は記録済み時間。下には時間の入力件数も表示する。
全件時間未入力なら合計はNaNで、グラフは「No duration data」と表示する。
途中に記録のない月があれば登録0件と表示するが、運動しなかったとは断定しない。
CSVに含まれる最初から最後の月だけを表示し、月途中のCSVでも自動で1か月分に補正しない。
月間比較では対象期間と入力率の違いを確認する。運動の効果や因果関係はこの集計では判断できない。

体重と運動を合わせた7件のテストで、日数・回数の区別、欠損と0、月境界、不正入力を確認した。
サンプルPNGの表示も確認。既存のPHP画面への組み込みはまだ行っていない。

面接での説明例：「同日に複数回の運動があるため、回数と日数を分けました。
時間未入力の記録があるので、合計や平均と一緒に時間の入力率も出しました。」

## Pythonで食事・栄養を分析する

```powershell
analysis/.venv/Scripts/python.exe analysis/nutrition_analysis.py analysis/sample_nutrition.csv
```

入力は1人分の`Date,Food,Calories (kcal),Protein (g)`。追加の列は集計に使用しない。
サンプルは架空データで、1日分すべての食事を表しているわけではない。
栄養値は0～999999.99、空欄は不明として読み込む。不正な日付・文字・負数はエラー。
Web登録ではカロリー必須だが、外部CSVで空欄がある場合も0にせず扱う。

### 計算方法と読み方

1. 日付で`groupby`し、食品の登録件数を数える。これは食事回数ではない。
2. カロリーとタンパク質それぞれについて、値がある食品数を`count`で数える。
3. 全食品の値がそろう栄養素だけ、`sum`の合計を表示する。
4. 値がある食品数÷登録食品数×100で、栄養値の入力率を出す。
5. 記録がない日を日付の並びに追加するが、栄養合計はNaNのままにする。

例：450.25kcal・タンパク質20.5gと、100kcal・タンパク質未入力の2品を登録。
カロリー合計は550.25kcal、タンパク質合計は不明、タンパク質入力率は50%。
タンパク質合計を20.5gや0gとして表示しない。
入力率100%も「その日に食べたすべての食品を記録した」ことは意味しない。

出力は`analysis/output/nutrition_daily.csv`と`nutrition_trend.png`。
CSVには食品件数、栄養値がある件数、日計、入力率を保存する。
グラフでは青緑の点と線が合計、下側の橙の×は栄養値が不完全、灰色の縦線は食品記録なし。
下側の状態マーカーの高さは栄養値を表していない。0を入力した日には0の点を表示する。
記録期間の途中に未記録日があれば線を途切れさせ、最初・最後の記録日の外側は表示しない。

この分析は登録した食品の傾向確認であり、必要な摂取量の判定や健康状態の診断は行わない。
個人のCSVは`analysis/private/`に保存して使う。生成物はGit対象外。
既存のWebグラフはまだPythonに置き換えていない。

体重・運動・食事の計11件のテストに成功し、架空データのグラフも表示確認した。
面接では「欠損を0で埋めると過小評価するため、栄養値の入力率と不完全な日を明示した」
という設計理由を説明できる。

## 実際のFitTrackの記録で使う

1. ローカルのFitTrackにログインする。履歴画面のCSVボタンは以前の方針により削除済み。
2. 同じブラウザで `http://localhost:8000/pages/export_history.php?type=weight` を開く。
   運動は `type=training`、食事は `type=nutrition`。実際の起動ポートに合わせる。
   月別なら `&month=2026-11` を付ける。省略すると全期間。
3. ダウンロードされたCSVを保存する。出力されるのはログイン本人の記録だけ。
   このエンドポイントはローカル版の機能で、公開済みサイトでの利用は前提にしない。
4. プロジェクト内に`analysis/private/`フォルダを作り、CSVを保存する。
5. 対応するPythonプログラムへCSVのパスを渡す。

全期間のCSVの場合は、プロジェクトフォルダで次を実行する。

```powershell
analysis/.venv/Scripts/python.exe analysis/weight_analysis.py analysis/private/fittrack-weight-all-time.csv
analysis/.venv/Scripts/python.exe analysis/training_analysis.py analysis/private/fittrack-training-all-time.csv
analysis/.venv/Scripts/python.exe analysis/nutrition_analysis.py analysis/private/fittrack-nutrition-all-time.csv
```

月別の出力ではファイル名の`all-time`を`2026-11`などに置き換える。
体重の移動平均を月初から正しく出すには、前月の測定値も必要なので全期間を推奨する。
月別CSVだけなら、そのCSV内の測定値だけで計算する。
出力CSVは日付の新しい順だが、Pythonで日付順に整理する。
記録のない期間は見出しだけのCSVになり、Pythonはデータなしのエラーを表示する。

Excelでも読めるUTF-8形式で、時間やタンパク質の未入力は空欄、0は数値として保存する。
食品名・運動名が数式として解釈されそうな場合、CSV上だけ先頭にアポストロフィを追加する。
DBの元の名前は変更しない。このためCSVの名前が元の表示と少し異なる場合がある。
既存Web画面のグラフはChart.jsのまま。Pythonのグラフはローカルで生成する別の分析である。

### CSV連携の検証

HTTPチェック847件とPython単体テスト11件に成功。
使い捨てDBの架空アカウントから出力したCSVを3つの分析関数へ渡し、
体重・時間未入力・栄養値の0と空欄・日本語と改行入り食品名を確認した。
実ユーザーのデータを取得して検証したものではない。履歴画面にCSVボタンは表示しない。

再検証する場合、ローカルDBを起動して次を実行する。

```powershell
New-Item -ItemType Directory -Force analysis/output/export-check
$env:FITTRACK_EXPORT_TEST_OUTPUT = (Resolve-Path analysis/output/export-check).Path
php tests/auth_http_test.php
Remove-Item Env:FITTRACK_EXPORT_TEST_OUTPUT
analysis/.venv/Scripts/python.exe analysis/check_export_pipeline.py analysis/output/export-check
```

テストCSVはGit対象外のoutputにのみ保存する。テスト用のDB記録はHTTPテスト終了時に削除される。

## 3つの分析を1ページのレポートにする

架空データで確認する場合：

```powershell
analysis/.venv/Scripts/python.exe analysis/build_report.py --weight analysis/sample_weight.csv --training analysis/sample_training.csv --nutrition analysis/sample_nutrition.csv --demo
```

生成された`analysis/output/report/index.html`をブラウザで開く。
体重・運動・食事のグラフ、対象期間、読み方、折りたたみ式の集計表を表示する。
集計CSVもそれぞれ保存できる。グラフはMatplotlibのPNGで、Chart.jsや外部通信を使わない。

本人のCSVで作る場合：

```powershell
analysis/.venv/Scripts/python.exe analysis/build_report.py --weight analysis/private/fittrack-weight-all-time.csv --training analysis/private/fittrack-training-all-time.csv --nutrition analysis/private/fittrack-nutrition-all-time.csv
```

3種類とも記録があるCSVが必要。異なる人のCSVを混ぜない。
`--demo`は架空データの表示用なので、実データでは外す。
入力が不正・空の場合はエラーにして、既存のHTMLを上書きしない。
同じ出力先で正常に再実行すると、前のレポートと画像・集計CSVを更新する。
レポートは生成時点の結果であり、DBの更新は自動反映されない。
既存のPHPダッシュボードの置き換えはまだ行っていない。

プログラムの流れは「CSV読み込み → 既存の分析関数 → PNG・集計CSV保存 → HTML作成」。
新しい集計式を別に作らず、これまで確認したPython関数を再利用している。
HTML内に表を入れるときは文字をエスケープし、実データの出力はGit対象外に保存する。

2026-12-01：全14件のPythonテスト、デモ生成、HTTP出力CSVからのレポート生成を確認。
栄養値が0だけの月でもグラフが潰れないよう余白を修正し、PNGの表示を確認した。
HTMLのブラウザ表示確認は未実施（自動操作のブラウザ制約）。
発表用の説明と確認結果は [分析デモの手順](../docs/ANALYSIS_DEMO_JA.md) を参照。
