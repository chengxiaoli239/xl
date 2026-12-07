import os
import unittest

os.environ.setdefault("QT_QPA_PLATFORM", "offscreen")

from PyQt5 import QtWidgets

from xy_client.services.ui.LuckyClientOppSite import Ui_MainWindow
from xy_client.services.ui.client_theme import (
    apply_main_window_theme,
    refresh_workbench_overview,
    refresh_local_betting_controls,
)


class PreviewWindow(QtWidgets.QMainWindow, Ui_MainWindow):
    def query_bet_details(self):
        pass

    def __init__(self):
        super().__init__()
        self.local_betting_enabled = False
        self.local_switch_calls = 0

    def enableLocalBetting(self):
        self.local_switch_calls += 1


class ClientThemeTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.app = QtWidgets.QApplication.instance() or QtWidgets.QApplication([])

    def test_account_tabs_and_query_controls_fit(self):
        window = PreviewWindow()
        try:
            window.setupUi(window)
            apply_main_window_theme(window)
            window.show()
            tabs = window.findChild(QtWidgets.QTabWidget, "accountTabs")

            self.assertEqual([tabs.tabText(i) for i in range(tabs.count())],
                             ["用户", "代理", "查询"])
            self.assertIs(tabs.widget(0), window.UserInfo)
            self.assertIs(tabs.widget(1), window.ProxyInfo)
            self.assertIs(tabs.widget(2), window.QueryGroup)

            tabs.setCurrentIndex(2)
            self.app.processEvents()
            self.assertFalse(window.period_val.geometry().intersects(
                window.category_label.geometry()))
            self.assertFalse(window.category_combo.geometry().intersects(
                window.query_btn.geometry()))
        finally:
            window.close()

    def test_history_table_keeps_all_fields_and_exposes_horizontal_scroll(self):
        window = PreviewWindow()
        try:
            window.setupUi(window)
            apply_main_window_theme(window)
            window.tableWidget.setColumnCount(14)
            window.resize(1280, 800)
            window.show()
            window.workspaceTabs.setCurrentIndex(1)
            self.app.processEvents()

            self.assertFalse(window.tableWidget.verticalHeader().isVisible())
            self.assertGreater(window.tableWidget.horizontalScrollBar().maximum(), 0)
            self.assertEqual(window.tableWidget.columnWidth(0), 96)
            self.assertEqual(window.tableWidget.columnWidth(1), 126)
            self.assertIn("横向滚动", window.tableWidget.toolTip())
            self.assertEqual(window.chrome_radio.text(), "Chrome")
            self.assertEqual(window.firefox_radio.text(), "Firefox")
        finally:
            window.close()

    def test_workspace_tabs_split_overview_from_betting_history(self):
        window = PreviewWindow()
        try:
            window.account_display_name = "测试账号"
            window.is_need_login = 1
            window.current_qihao = "20261207001"
            window.setupUi(window)
            apply_main_window_theme(window)

            tabs = window.findChild(QtWidgets.QTabWidget, "workspaceTabs")
            self.assertEqual([tabs.tabText(i) for i in range(tabs.count())],
                             ["工作台", "投注记录"])
            self.assertIs(window.tip_msg.parentWidget(), tabs.widget(0))
            self.assertIs(window.tableWidget.parentWidget(), tabs.widget(1))
            self.assertEqual(window.overviewAccountValue.text(), "测试账号")
            self.assertEqual(window.overviewBettingModeValue.text(), "云服务器")
            self.assertEqual(window.overviewSessionValue.text(), "已登录")
            self.assertEqual(window.overviewPeriodValue.text(), "20261207001")

            window.local_betting_enabled = True
            window.is_need_login = 0
            window.current_qihao = "20261207002"
            refresh_workbench_overview(window)
            self.assertEqual(window.overviewBettingModeValue.text(), "本地电脑")
            self.assertEqual(window.overviewSessionValue.text(), "等待登录")
            self.assertEqual(window.overviewPeriodValue.text(), "20261207002")

            window.tip_msg.setPlainText("测试运行动态")
            window.pushButton_2.click()
            self.assertEqual(window.tip_msg.toPlainText(), "")
        finally:
            window.close()

    def test_token_is_hidden_original_logo_and_local_switch_are_available(self):
        window = PreviewWindow()
        try:
            window.setupUi(window)
            apply_main_window_theme(window)

            self.assertTrue(window.token_label.isHidden())
            self.assertTrue(window.token_val.isHidden())
            self.assertEqual(window.verticalLayout.indexOf(window.horizontalLayout_5), -1)

            logo = window.findChild(QtWidgets.QLabel, "workbenchBrand")
            self.assertIsNotNone(logo)
            self.assertFalse(logo.pixmap().isNull())

            button = window.findChild(QtWidgets.QPushButton, "localBettingButton")
            self.assertIsNotNone(button)
            self.assertEqual(button.text(), "切换到本地电脑下注")
            button.click()
            self.assertEqual(window.local_switch_calls, 1)
        finally:
            window.close()

    def test_local_betting_menu_and_header_shortcut_share_state(self):
        window = QtWidgets.QWidget()
        window.local_betting_action = QtWidgets.QAction(window)
        window.localBettingButton = QtWidgets.QPushButton(window)
        try:
            refresh_local_betting_controls(window, local_enabled=False)
            self.assertEqual(window.local_betting_action.text(), "切换到本地电脑下注")
            self.assertEqual(window.localBettingButton.text(), "切换到本地电脑下注")
            self.assertTrue(window.localBettingButton.isEnabled())

            refresh_local_betting_controls(window, local_enabled=False, pending=True)
            self.assertEqual(window.local_betting_action.text(), "正在切换...")
            self.assertFalse(window.localBettingButton.isEnabled())

            refresh_local_betting_controls(window, local_enabled=True)
            self.assertEqual(window.localBettingButton.text(), "下注位置：本地电脑")
            self.assertFalse(window.local_betting_action.isEnabled())
        finally:
            window.close()


if __name__ == "__main__":
    unittest.main()
