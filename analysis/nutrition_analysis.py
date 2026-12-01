"""1人分の食事CSVを日別集計。未記録や不明な栄養値を0と区別する。"""
import argparse
from pathlib import Path

import pandas as pd
import matplotlib
matplotlib.use('Agg')
import matplotlib.pyplot as plt


def analyze(frame):
    required = {'Date', 'Food', 'Calories (kcal)', 'Protein (g)'}
    if not required.issubset(frame.columns) or frame.empty:
        raise ValueError('Provide nonempty Date, Food, Calories (kcal), Protein (g) columns.')
    data = frame.copy()
    dates = data['Date'].astype(str)
    if not dates.str.fullmatch(r'\d{4}-\d{2}-\d{2}').all():
        raise ValueError('Dates must use YYYY-MM-DD.')
    data['date'] = pd.to_datetime(dates, format='%Y-%m-%d', errors='raise')
    if data['Food'].isna().any() or data['Food'].astype(str).str.strip().eq('').any():
        raise ValueError('Food names cannot be empty.')
    for source, target in [('Calories (kcal)', 'calories'), ('Protein (g)', 'protein')]:
        raw = data[source].replace(r'^\s*$', float('nan'), regex=True)
        data[target] = pd.to_numeric(raw, errors='raise')
        if not data[target].dropna().between(0, 999999.99).all():
            raise ValueError(f'{source} must be blank or a number from 0 to 999999.99.')
    groups = data.groupby('date', sort=True)
    daily = pd.DataFrame({'food_entries': groups.size()})
    for nutrient in ['calories', 'protein']:
        daily[nutrient + '_known_entries'] = groups[nutrient].count()
        # 1品でも栄養値が不明なら、その日の合計は不明にする。
        complete = daily[nutrient + '_known_entries'].eq(daily['food_entries'])
        daily[nutrient + '_total'] = groups[nutrient].sum(min_count=1).where(complete)
    dates = pd.date_range(daily.index.min(), daily.index.max(), freq='D')
    daily = daily.reindex(dates)
    for column in ['food_entries', 'calories_known_entries', 'protein_known_entries']:
        daily[column] = daily[column].fillna(0).astype(int)
    for nutrient in ['calories', 'protein']:
        daily[nutrient + '_coverage_percent'] = (
            daily[nutrient + '_known_entries'] / daily['food_entries'].replace(0, float('nan')) * 100
        ).round(1)
    daily.index.name = 'date'
    return daily


def save_chart(daily, destination):
    # 軸外の状態マーカーを自動レイアウトへ渡すと、0だけの月で軸が潰れる。
    # 2段のグラフとマーカー・日付用の余白を明示的に確保する。
    fig, axes = plt.subplots(2, 1, figsize=(10, 7), sharex=True)
    fig.subplots_adjust(left=.09, right=.98, top=.90, hspace=.55)
    for ax, nutrient, unit in zip(axes, ['calories', 'protein'], ['kcal', 'g']):
        ax.plot(daily.index, daily[nutrient + '_total'], 'o-', color='#087f8c',
                label='Total of recorded foods (all values known)')
        incomplete = daily['food_entries'].gt(0) & daily[nutrient + '_total'].isna()
        absent = daily['food_entries'].eq(0)
        # マーカーの高さは栄養値ではなく、グラフ下の状態表示位置。
        for mask, marker, color, label in [
            (incomplete, 'x', '#c47721', 'Incomplete values'),
            (absent, '|', '#8a94a6', 'No food entries'),
        ]:
            ax.plot(daily.index[mask], [-.08] * int(mask.sum()), linestyle='none',
                    marker=marker, color=color, transform=ax.get_xaxis_transform(),
                    clip_on=False, label=label)
        ax.set(title=f'{nutrient.title()} in recorded foods', ylabel=unit)
        maximum = daily[nutrient + '_total'].max()
        ax.set_ylim(0, max(1, float(maximum) * 1.4) if pd.notna(maximum) else 1)
        ax.tick_params(axis='x', pad=22)
        ax.grid(alpha=.2)
        ax.legend(fontsize=8, loc='upper left', bbox_to_anchor=(0, 1.02))
    fig.suptitle('FitTrack | Daily nutrition records')
    fig.autofmt_xdate(bottom=.18)
    fig.savefig(destination, dpi=150)
    plt.close(fig)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('csv', type=Path)
    parser.add_argument('--output', type=Path, default=Path(__file__).parent / 'output')
    args = parser.parse_args()
    try:
        daily = analyze(pd.read_csv(args.csv, encoding='utf-8-sig'))
    except (ValueError, OSError) as error:
        parser.error(str(error))
    args.output.mkdir(parents=True, exist_ok=True)
    daily.to_csv(args.output / 'nutrition_daily.csv', encoding='utf-8-sig')
    save_chart(daily, args.output / 'nutrition_trend.png')
    print(daily.to_string())
    print('Totals cover recorded foods only, not necessarily everything eaten that day.')


if __name__ == '__main__':
    main()
