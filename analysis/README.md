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
ローカルの体重CSVエクスポートと同じ列名だが、そのエクスポート処理は今回の変更に含めない。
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
