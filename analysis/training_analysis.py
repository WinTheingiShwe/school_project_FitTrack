"""1人分の運動CSVを月別に集計する。未入力の時間は0に変えない。"""
import argparse
from pathlib import Path

import pandas as pd
import matplotlib
matplotlib.use('Agg')
import matplotlib.pyplot as plt
from matplotlib.ticker import MaxNLocator


def analyze(frame):
    required = {'Date', 'Training', 'Duration (minutes)'}
    if not required.issubset(frame.columns) or frame.empty:
        raise ValueError('Provide nonempty Date, Training, Duration (minutes) columns.')
    data = frame.copy()
    dates = data['Date'].astype(str)
    if not dates.str.fullmatch(r'\d{4}-\d{2}-\d{2}').all():
        raise ValueError('Dates must use YYYY-MM-DD.')
    data['Date'] = pd.to_datetime(dates, format='%Y-%m-%d', errors='raise')
    if data['Training'].isna().any() or data['Training'].astype(str).str.strip().eq('').any():
        raise ValueError('Training names cannot be empty.')
    # 空欄だけを欠損値にする。不正な文字列を欠損として黙って消さない。
    raw = data['Duration (minutes)'].replace(r'^\s*$', float('nan'), regex=True)
    data['minutes'] = pd.to_numeric(raw, errors='raise')
    known = data['minutes'].dropna()
    if not (known.between(0, 1440) & known.mod(1).eq(0)).all():
        raise ValueError('Duration must be blank or whole minutes from 0 to 1440.')
    data['month'] = data['Date'].dt.to_period('M')
    groups = data.groupby('month', sort=True)
    monthly = pd.DataFrame({
        'sessions': groups.size(),
        'training_days': groups['Date'].nunique(),
        'timed_sessions': groups['minutes'].count(),
        'recorded_minutes': groups['minutes'].sum(min_count=1),
        'average_known_minutes': groups['minutes'].mean().round(2),
    })
    # CSVに記録がない月は「記録0件」。運動しなかったとは断定しない。
    months = pd.period_range(monthly.index.min(), monthly.index.max(), freq='M')
    monthly = monthly.reindex(months)
    for column in ['sessions', 'training_days', 'timed_sessions']:
        monthly[column] = monthly[column].fillna(0).astype(int)
    monthly['duration_coverage_percent'] = (
        monthly['timed_sessions'] / monthly['sessions'].replace(0, float('nan')) * 100
    ).round(1)
    monthly.index.name = 'month'
    return monthly


def save_chart(monthly, destination):
    labels = monthly.index.astype(str)
    positions = list(range(len(monthly)))
    fig, axes = plt.subplots(2, 1, figsize=(10, 7), layout='constrained')
    axes[0].bar([p - .2 for p in positions], monthly['sessions'], width=.4, label='Recorded sessions', color='#087f8c')
    axes[0].bar([p + .2 for p in positions], monthly['training_days'], width=.4, label='Distinct training days', color='#8a94a6')
    axes[0].set(title='FitTrack | Monthly training records', ylabel='Count')
    axes[0].legend()
    axes[0].yaxis.set_major_locator(MaxNLocator(integer=True))
    axes[1].bar(positions, monthly['recorded_minutes'], color='#087f8c')
    for position, (_, row) in enumerate(monthly.iterrows()):
        label = ('No duration data' if pd.isna(row['recorded_minutes'])
                 else f"{int(row['timed_sessions'])}/{int(row['sessions'])} timed")
        height = 0 if pd.isna(row['recorded_minutes']) else row['recorded_minutes']
        axes[1].annotate(label, (position, height), xytext=(0, 5), textcoords='offset points', ha='center')
    axes[1].set(title='Recorded minutes only (may be incomplete)', ylabel='Minutes')
    axes[1].margins(y=.25)
    for ax in axes:
        ax.set_xlim(-.6, len(monthly) - .4)
        ax.set_xticks(positions, labels, rotation=30)
        ax.grid(axis='y', alpha=.2)
        ax.set_axisbelow(True)
    fig.savefig(destination, dpi=150)
    plt.close(fig)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('csv', type=Path)
    parser.add_argument('--output', type=Path, default=Path(__file__).parent / 'output')
    args = parser.parse_args()
    try:
        monthly = analyze(pd.read_csv(args.csv, encoding='utf-8-sig'))
    except (ValueError, OSError) as error:
        parser.error(str(error))
    args.output.mkdir(parents=True, exist_ok=True)
    monthly.to_csv(args.output / 'training_monthly.csv', encoding='utf-8-sig')
    save_chart(monthly, args.output / 'training_trend.png')
    print(monthly.to_string())
    print('Totals cover supplied records only; missing durations and partial months need care.')


if __name__ == '__main__':
    main()
