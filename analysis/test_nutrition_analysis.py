import unittest
import pandas as pd
from nutrition_analysis import analyze


class NutritionTests(unittest.TestCase):
    def frame(self, dates, calories, protein):
        return pd.DataFrame({'Date': dates, 'Food': ['Food'] * len(dates),
                             'Calories (kcal)': calories, 'Protein (g)': protein})

    def test_daily_totals_and_partial_protein(self):
        result = analyze(self.frame(['2026-11-01'] * 2, [450.25, 100], [20.5, None])).iloc[0]
        self.assertEqual(result['food_entries'], 2)
        self.assertEqual(result['calories_total'], 550.25)
        self.assertTrue(pd.isna(result['protein_total']))
        self.assertEqual(result['protein_coverage_percent'], 50)

    def test_missing_day_zero_and_complete_values(self):
        result = analyze(self.frame(['2026-11-03', '2026-11-01', '2026-11-01'], [0, 100, 200], [0, 10, 20]))
        self.assertEqual(result.loc['2026-11-01', 'protein_total'], 30)
        self.assertEqual(result.loc['2026-11-02', 'food_entries'], 0)
        self.assertTrue(pd.isna(result.loc['2026-11-02', 'calories_total']))
        self.assertTrue(pd.isna(result.loc['2026-11-02', 'protein_coverage_percent']))
        self.assertEqual(result.loc['2026-11-03', 'protein_total'], 0)

    def test_unknown_calories(self):
        result = analyze(self.frame(['2026-11-01'], [None], [12])).iloc[0]
        self.assertTrue(pd.isna(result['calories_total']))
        self.assertEqual(result['protein_total'], 12)

    def test_invalid_input(self):
        for field in ['Calories (kcal)', 'Protein (g)']:
            for value in [-1, 1000000, 'abc', float('inf')]:
                data = self.frame(['2026-11-01'], [100], [10])
                data[field] = value
                with self.subTest(field=field, value=value), self.assertRaises(ValueError):
                    analyze(data)
        with self.assertRaises(ValueError):
            analyze(self.frame(['2026-02-30'], [100], [10]))
        with self.assertRaises(ValueError):
            analyze(self.frame([], [], []))


if __name__ == '__main__':
    unittest.main()
