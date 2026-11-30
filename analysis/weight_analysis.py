"""体重CSV → 日別集計CSVとグラフ。sample_weight.csvは架空データ。"""
import argparse
from pathlib import Path

import pandas as pd
import matplotlib
matplotlib.use('Agg')  # ウィンドウを開かずにPNGを保存する。
import matplotlib.pyplot as plt


def analyze(frame):
    """1人分を日付順に整理。移動平均は当日と直前6日の測定値で計算。"""
    if not {'Date', 'Weight (kg)'}.issubset(frame.columns):
        raise ValueError('CSV needs Date and Weight (kg) columns.')
    if frame.empty:
        raise ValueError('No measurements in CSV.')
    dates = frame['Date'].astype(str)
    if not dates.str.fullmatch(r'\d{4}-\d{2}-\d{2}').all():
        raise ValueError('Dates must use YYYY-MM-DD.')
    dates = pd.to_datetime(dates, format='%Y-%m-%d', errors='raise')
    if dates.duplicated().any():
        raise ValueError('Use one measurement per date, for one person only.')
    weights = pd.to_numeric(frame['Weight (kg)'], errors='raise')
    if not weights.between(1, 300).all():
        raise ValueError('Weight must be recorded and between 1 and 300 kg.')
    measured = pd.Series(weights.to_numpy(), index=pd.DatetimeIndex(dates), name='weight_kg').sort_index()
    # 記録のない日も日付だけ追加する。体重はNaNのままで0にしない。
    daily = measured.reindex(pd.date_range(measured.index.min(), measured.index.max(), freq='D'))
    result = daily.to_frame()
    result.index.name = 'date'
    result['measurements_7d'] = daily.rolling(7, min_periods=1).count().astype(int)
    # 7行＝7暦日。少なくとも2回測定した期間だけ平均を表示する。
    result['moving_average_7d_kg'] = daily.rolling(7, min_periods=2).mean().round(2)
    return result


def save_chart(result, destination):
    fig, ax = plt.subplots(figsize=(10, 5), layout='constrained')
    ax.plot(result.index, result['weight_kg'], 'o-', color='#8a94a6', label='Recorded weight')
    ax.plot(result.index, result['moving_average_7d_kg'], color='#087f8c', linewidth=2.5,
            label='7-day mean (at least 2 measurements)')
    ax.set(title='FitTrack | Weight trend', xlabel='Date', ylabel='Weight (kg)')
    ax.grid(alpha=0.2)
    ax.legend(loc='best')
    fig.autofmt_xdate()
    fig.savefig(destination, dpi=150)
    plt.close(fig)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('csv', type=Path, help='One person: Date, Weight (kg)')
    parser.add_argument('--output', type=Path, default=Path(__file__).parent / 'output')
    args = parser.parse_args()
    try:
        result = analyze(pd.read_csv(args.csv, encoding='utf-8-sig'))
    except (ValueError, OSError) as error:
        parser.error(str(error))
    args.output.mkdir(parents=True, exist_ok=True)
    result.to_csv(args.output / 'weight_daily.csv', encoding='utf-8-sig', float_format='%.2f')
    save_chart(result, args.output / 'weight_trend.png')
    recorded = result['weight_kg'].dropna()
    print(f'Measurements: {len(recorded)} / {len(result)} calendar days')
    if len(recorded) >= 2:
        print(f'Change from first to latest: {recorded.iloc[-1] - recorded.iloc[0]:+.2f} kg')
    else:
        print('Change: unavailable (need at least 2 dates)')
    print(f'Output: {args.output.resolve()}')


if __name__ == '__main__':
    main()
