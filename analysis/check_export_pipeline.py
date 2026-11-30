"""HTTPテストが出力した架空CSVを、実際の分析関数で確認する。"""
import argparse
from pathlib import Path
import pandas as pd
from weight_analysis import analyze as weight_analysis
from training_analysis import analyze as training_analysis
from nutrition_analysis import analyze as nutrition_analysis


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('directory', type=Path)
    args = parser.parse_args()
    def read(kind):
        return pd.read_csv(args.directory / f'fittrack-{kind}-2005-02.csv', encoding='utf-8-sig')
    weight = weight_analysis(read('weight'))
    assert weight['weight_kg'].dropna().tolist() == [70.25, 70.25]
    assert weight['moving_average_7d_kg'].isna().all()
    training = training_analysis(read('training')).iloc[0]
    assert training['sessions'] == 2 and training['training_days'] == 2
    assert pd.isna(training['recorded_minutes'])
    raw = read('nutrition')
    assert raw.loc[1, 'Food'] == 'おにぎり, "梅"\n小さめ'
    nutrition = nutrition_analysis(raw)
    assert pd.isna(nutrition.loc['2005-02-01', 'protein_total'])
    assert nutrition.loc['2005-02-28', 'protein_total'] == 0
    assert nutrition.loc['2005-02-01', 'calories_total'] == 0
    print('HTTP CSV -> Python: all three analyses passed.')


if __name__ == '__main__':
    main()
