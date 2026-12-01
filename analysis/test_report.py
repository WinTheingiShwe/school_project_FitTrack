from pathlib import Path
import tempfile
import unittest
import warnings
import pandas as pd
from build_report import build_report
from nutrition_analysis import analyze as analyze_nutrition, save_chart as chart_nutrition


class ReportTests(unittest.TestCase):
    def test_zero_nutrition_month_renders_without_layout_warning(self):
        daily = analyze_nutrition(pd.DataFrame({
            'Date': ['2005-02-01', '2005-02-28'],
            'Food': ['Sample A', 'Sample B'],
            'Calories (kcal)': [0, 0],
            'Protein (g)': [None, 0],
        }))
        with tempfile.TemporaryDirectory() as directory:
            with warnings.catch_warnings():
                warnings.filterwarnings('error', message='constrained_layout.*')
                chart_nutrition(daily, Path(directory) / 'nutrition.png')
            self.assertGreater((Path(directory) / 'nutrition.png').stat().st_size, 1000)

    def test_report_builds_all_artifacts(self):
        source = Path(__file__).parent
        with tempfile.TemporaryDirectory() as directory:
            output = Path(directory)
            page = build_report(source / 'sample_weight.csv', source / 'sample_training.csv',
                                source / 'sample_nutrition.csv', output, demo=True)
            html = page.read_text(encoding='utf-8')
            self.assertIn('架空データのデモ', html)
            self.assertIn('未入力・不明', html)
            self.assertEqual(html.count('<section '), 3)
            for kind in ['weight', 'training', 'nutrition']:
                self.assertGreater((output / f'{kind}.png').stat().st_size, 1000)
                self.assertTrue((output / f'{kind}.csv').is_file())

    def test_invalid_input_does_not_overwrite_existing_report(self):
        source = Path(__file__).parent
        with tempfile.TemporaryDirectory() as directory:
            output = Path(directory)
            page = output / 'index.html'
            page.write_text('existing report', encoding='utf-8')
            with self.assertRaises(ValueError):
                build_report(source / 'sample_weight.csv', source / 'sample_training.csv',
                             source / 'sample_weight.csv', output)
            self.assertEqual(page.read_text(), 'existing report')


if __name__ == '__main__':
    unittest.main()
