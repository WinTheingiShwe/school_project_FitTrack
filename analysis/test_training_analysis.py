import unittest
import pandas as pd
from training_analysis import analyze


class TrainingTests(unittest.TestCase):
    def frame(self, dates, durations):
        return pd.DataFrame({'Date': dates, 'Training': ['Walking'] * len(dates), 'Duration (minutes)': durations})

    def test_sessions_days_and_missing_duration(self):
        result = analyze(self.frame(['2026-09-05', '2026-09-05', '2026-09-12'], [30, 10, None])).iloc[0]
        self.assertEqual(result['sessions'], 3)
        self.assertEqual(result['training_days'], 2)
        self.assertEqual(result['recorded_minutes'], 40)
        self.assertEqual(result['average_known_minutes'], 20)
        self.assertEqual(result['duration_coverage_percent'], 66.7)

    def test_unknown_zero_and_absent_month_differ(self):
        result = analyze(self.frame(['2026-09-01', '2026-11-01'], [None, 0]))
        self.assertTrue(pd.isna(result.iloc[0]['recorded_minutes']))
        self.assertEqual(result.iloc[1]['sessions'], 0)
        self.assertTrue(pd.isna(result.iloc[1]['duration_coverage_percent']))
        self.assertEqual(result.iloc[2]['recorded_minutes'], 0)
        self.assertEqual(result.iloc[2]['duration_coverage_percent'], 100)

    def test_invalid_values(self):
        for duration in [-1, 1441, 1.5, 'abc', float('inf')]:
            with self.subTest(duration=duration), self.assertRaises(ValueError):
                analyze(self.frame(['2026-11-01'], [duration]))
        with self.assertRaises(ValueError):
            analyze(self.frame(['2026-02-30'], [20]))
        with self.assertRaises(ValueError):
            analyze(self.frame([], []))


if __name__ == '__main__':
    unittest.main()
