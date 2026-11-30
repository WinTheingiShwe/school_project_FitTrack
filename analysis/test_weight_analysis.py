import unittest
import pandas as pd
from weight_analysis import analyze


class WeightAnalysisTests(unittest.TestCase):
    def frame(self, dates, values):
        return pd.DataFrame({'Date': dates, 'Weight (kg)': values})

    def test_calendar_window_across_month_and_missing_days(self):
        result = analyze(self.frame(['2026-11-07', '2026-10-31', '2026-11-01'], [80, 70, 72]))
        self.assertEqual(result.loc['2026-11-01', 'moving_average_7d_kg'], 71)
        self.assertEqual(result.loc['2026-11-07', 'moving_average_7d_kg'], 76)
        self.assertEqual(result.loc['2026-11-07', 'measurements_7d'], 2)
        self.assertTrue(pd.isna(result.loc['2026-11-02', 'weight_kg']))

    def test_single_measurement_has_no_mean(self):
        result = analyze(self.frame(['2026-11-01'], [70]))
        self.assertTrue(pd.isna(result.iloc[0]['moving_average_7d_kg']))

    def test_old_measurement_excluded(self):
        result = analyze(self.frame(['2026-11-01', '2026-11-10'], [70, 72]))
        self.assertTrue(pd.isna(result.iloc[-1]['moving_average_7d_kg']))

    def test_invalid_data_rejected(self):
        for dates, values in [(['2026-11-01'] * 2, [70, 71]), (['2026-02-30'], [70]),
                              (['2026-11-01'], [None]), (['2026-11-01'], [0]),
                              (['2026-11-01'], [float('inf')]), ([], [])]:
            with self.subTest(dates=dates, values=values), self.assertRaises(ValueError):
                analyze(self.frame(dates, values))


if __name__ == '__main__':
    unittest.main()
