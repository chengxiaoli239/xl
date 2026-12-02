import unittest

from xy_client.services.ui.window_geometry import fit_main_window_size, ui_font_family


class MainWindowGeometryTest(unittest.TestCase):
    def test_font_family_matches_desktop_platform(self):
        self.assertEqual(ui_font_family("Windows"), "Microsoft YaHei")
        self.assertEqual(ui_font_family("Darwin"), "PingFang SC")

    def test_2014_laptop_screen_keeps_window_inside_available_area(self):
        geometry = fit_main_window_size(1280, 752)

        self.assertEqual(geometry["width"], 1248)
        self.assertEqual(geometry["height"], 680)
        self.assertEqual(geometry["minimum_width"], 1024)
        self.assertEqual(geometry["minimum_height"], 680)

    def test_large_screen_keeps_existing_workbench_size(self):
        geometry = fit_main_window_size(1920, 1080)

        self.assertEqual(geometry["width"], 1360)
        self.assertEqual(geometry["height"], 860)
        self.assertEqual(geometry["minimum_width"], 1024)
        self.assertEqual(geometry["minimum_height"], 700)

    def test_small_screen_lowers_minimum_size_to_fit(self):
        geometry = fit_main_window_size(900, 650)

        self.assertEqual(geometry["width"], 868)
        self.assertEqual(geometry["height"], 578)
        self.assertEqual(geometry["minimum_width"], 868)
        self.assertEqual(geometry["minimum_height"], 578)


if __name__ == "__main__":
    unittest.main()
