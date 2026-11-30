"""3種類のCSVから、ローカルで開くHTML分析レポートを生成する。"""
import argparse
from html import escape
from pathlib import Path

import pandas as pd
from weight_analysis import analyze as analyze_weight, save_chart as chart_weight
from training_analysis import analyze as analyze_training, save_chart as chart_training
from nutrition_analysis import analyze as analyze_nutrition, save_chart as chart_nutrition


def build_report(weight_path, training_path, nutrition_path, output, demo=False):
    # 全CSVを検証してから出力を始める。不正な入力があればエラーにする。
    results = []
    definitions = [
        ('weight', '体重の推移', weight_path, analyze_weight, chart_weight,
         '灰色は測定値、青緑は当日と直前6日間の平均です。測定が2件以上ある期間だけ平均を表示します。'),
        ('training', '月別の運動記録', training_path, analyze_training, chart_training,
         '登録回数と運動した日数を区別します。時間の合計と平均は入力済みの値だけを使います。月途中や入力率の違いに注意してください。'),
        ('nutrition', '日別の食事記録', nutrition_path, analyze_nutrition, chart_nutrition,
         '登録食品の栄養値がすべて分かる日だけ合計を表示します。下側の×は不完全、縦線は記録なしです。食べた全量を記録したとは限りません。'),
    ]
    for key, title, path, analyze, chart, explanation in definitions:
        data = analyze(pd.read_csv(path, encoding='utf-8-sig'))
        results.append((key, title, data, chart, explanation))
    output = Path(output)
    output.mkdir(parents=True, exist_ok=True)
    sections = []
    for key, title, data, chart, explanation in results:
        chart(data, output / f'{key}.png')
        data.to_csv(output / f'{key}.csv', encoding='utf-8-sig')
        start, end = str(data.index.min())[:10], str(data.index.max())[:10]
        table = data.to_html(na_rep='未入力・不明', border=0, escape=True, float_format=lambda value: f'{value:,.2f}')
        sections.append(f'''<section id="{key}">
<h2>{escape(title)}</h2><p class="period">対象：{escape(start)} ～ {escape(end)}</p>
<p>{escape(explanation)}</p>
<img src="{key}.png" alt="{escape(title)}のグラフ。数値は下の集計表でも確認できます。">
<details><summary>集計表を見る（列名はPythonの出力と同じ）</summary><div class="table-scroll">{table}</div></details>
<p><a href="{key}.csv" download>集計CSVを保存</a></p></section>''')
    label = '架空データのデモ' if demo else '指定されたCSVの分析'
    html = '''<!doctype html><html lang="ja"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>FitTrack | Python分析レポート</title><style>
*{box-sizing:border-box}body{margin:0;background:#f3f6f8;color:#233345;font-family:system-ui,sans-serif;line-height:1.8}
main{max-width:1100px;margin:auto;padding:32px 20px}header{background:#123d47;color:white;padding:32px;border-radius:18px}
h1{font-size:clamp(24px,4vw,36px);margin:8px 0}header p{margin:8px 0}.badge{color:#b9f3e6;font-weight:bold}
nav{display:flex;gap:20px;flex-wrap:wrap;padding:20px 0}a{color:#087b83}section{background:white;border:1px solid #dce5e8;border-radius:16px;padding:24px;margin-bottom:24px}
h2{margin:0}.period{color:#556573}img{width:100%;height:auto}summary{cursor:pointer;font-weight:bold}
.table-scroll{overflow:auto}table{border-collapse:collapse;width:100%;font-size:14px;white-space:nowrap}th,td{border-bottom:1px solid #dce5e8;padding:8px;text-align:right}
th{background:#edf5f5}footer{color:#556573} @media(max-width:600px){main{padding:16px 10px}section,header{padding:16px}}
</style></head><body><main><header><span class="badge">PYTHON · PANDAS · MATPLOTLIB</span>
<h1>FitTrack 分析レポート</h1><p>''' + label + '''</p>
<p>入力CSVの記録から集計した、ローカル閲覧用のレポートです。</p></header>
<nav aria-label="分析項目"><a href="#weight">体重</a><a href="#training">運動</a><a href="#nutrition">食事</a></nav>
<p>記録のない値は0で補いません。3種類の対象期間は異なる場合があります。CSVを更新したらレポートを再生成してください。</p>
''' + '\n'.join(sections) + '''<footer>このレポートは記録の傾向確認用です。運動・食事と体重の因果関係や健康状態を判定するものではありません。<br>
実データのレポートには個人情報が含まれます。共有前に内容を確認してください。</footer></main></body></html>'''
    destination = output / 'index.html'
    destination.write_text(html, encoding='utf-8')
    return destination


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--weight', required=True, type=Path)
    parser.add_argument('--training', required=True, type=Path)
    parser.add_argument('--nutrition', required=True, type=Path)
    parser.add_argument('--output', type=Path, default=Path(__file__).parent / 'output' / 'report')
    parser.add_argument('--demo', action='store_true', help='架空データ使用時にデモと表示する')
    args = parser.parse_args()
    try:
        path = build_report(args.weight, args.training, args.nutrition, args.output, args.demo)
    except (ValueError, OSError) as error:
        parser.error(str(error))
    print(f'Open in your browser: {path.resolve()}')


if __name__ == '__main__':
    main()
