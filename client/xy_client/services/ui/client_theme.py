"""Shared visual treatment for the Lucky5 desktop client."""

import platform
import sys
from pathlib import Path

from PyQt5 import QtCore, QtGui, QtWidgets

from xy_client.services.ui.window_geometry import fit_main_window_size, ui_font_family


STYLESHEET = """
QMainWindow, QDialog { background: #f2f5fa; color: #17263b; }
QWidget#centralwidget { background: #f2f5fa; }
QLabel { color: #34445a; background: transparent; }
QGroupBox {
    background: #ffffff;
    border: 1px solid #dbe3ed;
    border-radius: 10px;
    margin-top: 16px;
    padding: 14px 12px 12px;
    font-size: 13px;
    font-weight: 600;
    color: #1d2d43;
}
QGroupBox::title {
    subcontrol-origin: margin;
    subcontrol-position: top left;
    left: 14px;
    padding: 0 7px;
    background: #ffffff;
}
QLineEdit, QComboBox, QSpinBox, QPlainTextEdit, QListWidget {
    background: #ffffff;
    color: #1d2d43;
    border: 1px solid #ccd7e5;
    border-radius: 7px;
    padding: 5px 9px;
    selection-background-color: #dce8ff;
}
QLineEdit, QComboBox, QSpinBox { min-height: 26px; }
QLineEdit:focus, QComboBox:focus, QSpinBox:focus, QPlainTextEdit:focus {
    border: 1px solid #4778d4;
}
QLineEdit:read-only { background: #f5f7fb; color: #5d6c80; }
QPushButton {
    background: #f7f9fc;
    color: #263950;
    border: 1px solid #cbd7e5;
    border-radius: 7px;
    padding: 6px 12px;
    min-height: 28px;
    font-weight: 600;
}
QPushButton:hover { background: #edf3ff; border-color: #9bb5e5; }
QPushButton:pressed { background: #dce8ff; }
QPushButton:disabled { color: #9aa7b8; background: #f2f4f7; }
QPushButton[role="primary"], QDialogButtonBox QPushButton:default {
    color: #ffffff;
    background: #285fc4;
    border-color: #285fc4;
}
QPushButton[role="primary"]:hover, QDialogButtonBox QPushButton:default:hover {
    background: #1f50ad;
}
QTableWidget {
    background: #ffffff;
    alternate-background-color: #f6f8fc;
    color: #203149;
    border: 1px solid #dbe3ed;
    border-radius: 9px;
    gridline-color: #edf1f6;
    selection-background-color: #e6efff;
    selection-color: #183a72;
}
QTableWidget::item { padding: 6px 8px; border-bottom: 1px solid #edf1f6; }
QTableWidget::item:selected { background: #e6efff; color: #183a72; }
QHeaderView::section {
    background: #edf2f8;
    color: #43546b;
    border: 0;
    border-bottom: 1px solid #dbe3ed;
    padding: 9px 8px;
    font-weight: 600;
}
QMenuBar, QStatusBar { background: #ffffff; color: #43546b; }
QMenuBar::item:selected, QMenu::item:selected { background: #e6efff; }
QMenu { background: #ffffff; border: 1px solid #dbe3ed; }
QCheckBox, QRadioButton { color: #43546b; spacing: 7px; }
QScrollBar:vertical { width: 9px; background: #f0f3f8; border: 0; margin: 2px; }
QScrollBar::handle:vertical { background: #c1ccda; border-radius: 4px; min-height: 30px; }
QScrollBar:horizontal { height: 13px; background: #edf1f7; border: 0; margin: 2px 4px; }
QScrollBar::handle:horizontal { background: #9eafc4; border-radius: 5px; min-width: 38px; }
QScrollBar::handle:horizontal:hover { background: #7188a5; }
QFrame#workbenchHeader { background: qlineargradient(x1:0, y1:0, x2:1, y2:1, stop:0 #172b49, stop:1 #244d80); border: 0; border-radius: 12px; }
QLabel#workbenchBrand { color: #ffffff; background: transparent; border: 0; font-size: 16px; font-weight: 700; }
QLabel#workbenchTitle { color: #ffffff; font-size: 17px; font-weight: 700; }
QLabel#workbenchSubtitle { color: #c4d3e8; font-size: 10px; }
QLabel#workbenchStatus { color: #d8fff2; background: rgba(22, 155, 126, 70); border: 1px solid rgba(159, 237, 216, 75); border-radius: 7px; padding: 6px 11px; font-weight: 600; }
QPushButton#localBettingButton { color: #ffffff; background: #16866f; border-color: #16866f; min-height: 34px; }
QPushButton#localBettingButton:hover { background: #11735f; border-color: #11735f; }
QPushButton#localBettingButton:disabled { color: #ddfff5; background: rgba(22, 134, 111, 105); border-color: rgba(159, 237, 216, 75); }
QTabWidget#accountTabs::pane { background: #ffffff; border: 1px solid #dbe3ed; border-radius: 10px; top: -1px; }
QTabWidget#accountTabs QGroupBox { background: #ffffff; border: 0; margin-top: 0; padding: 4px; }
QTabBar::tab { background: transparent; color: #62738a; border: 0; border-bottom: 2px solid transparent; padding: 9px 17px; min-width: 50px; }
QTabBar::tab:selected { color: #285fc4; background: #ffffff; border-bottom-color: #3977dc; font-weight: 700; }
QTabBar::tab:hover { color: #285fc4; }
QTabWidget#workspaceTabs::pane { background: #ffffff; border: 1px solid #dbe3ed; border-radius: 10px; top: -1px; }
QTabWidget#workspaceTabs QTabBar::tab { padding: 10px 18px; min-width: 72px; }
QFrame#overviewSummary { background: #f7f9fc; border: 1px solid #dbe3ed; border-radius: 10px; }
QLabel#overviewFieldLabel { color: #66778c; font-size: 9pt; }
QLabel#overviewFieldValue { color: #1d2d43; font-size: 12pt; font-weight: 700; }
QLabel#workspaceSectionTitle { color: #1d2d43; font-size: 12pt; font-weight: 700; }
"""


def apply_dialog_theme(dialog):
    dialog.setStyleSheet(STYLESHEET)
    dialog.setFont(QtGui.QFont(ui_font_family(platform.system()), 10))


def refresh_local_betting_controls(window, local_enabled, pending=False):
    """Keep the visible shortcut and legacy account-menu action in sync."""
    if pending:
        label = "正在切换..."
        enabled = False
    elif local_enabled:
        label = "下注位置：本地电脑"
        enabled = False
    else:
        label = "切换到本地电脑下注"
        enabled = True

    for name in ("local_betting_action", "localBettingButton"):
        control = getattr(window, name, None)
        if control is not None:
            control.setText(label)
            control.setEnabled(enabled)


def refresh_workbench_overview(window):
    """Refresh overview labels from local client state without making network calls."""
    account = str(getattr(window, "account_display_name", "") or "当前账号")
    local_enabled = bool(getattr(window, "local_betting_enabled", False))
    logged_in = getattr(window, "is_need_login", 0) == 1
    current_period = str(getattr(window, "current_qihao", "") or "等待同步")

    values = (
        ("overviewAccountValue", account),
        ("overviewBettingModeValue", "本地电脑" if local_enabled else "云服务器"),
        ("overviewSessionValue", "已登录" if logged_in else "等待登录"),
        ("overviewPeriodValue", current_period),
    )
    for name, value in values:
        label = getattr(window, name, None)
        if label is not None and label.text() != value:
            label.setText(value)


def apply_main_window_theme(window):
    window.setStyleSheet(STYLESHEET)
    window.setFont(QtGui.QFont(ui_font_family(platform.system()), 10))
    screen = window.screen() or QtWidgets.QApplication.primaryScreen()
    if screen:
        available = screen.availableGeometry()
        geometry = fit_main_window_size(available.width(), available.height())
    else:
        geometry = fit_main_window_size(1360, 932)
    window.setMinimumSize(geometry["minimum_width"], geometry["minimum_height"])
    window.resize(geometry["width"], geometry["height"])

    layout = window.verticalLayout_6
    layout.setContentsMargins(18, 14, 18, 16)
    layout.setSpacing(12)

    header = QtWidgets.QFrame(window.centralwidget)
    header.setObjectName("workbenchHeader")
    header.setFixedHeight(72)
    row = QtWidgets.QHBoxLayout(header)
    row.setContentsMargins(18, 10, 18, 10)
    row.setSpacing(13)

    brand = QtWidgets.QLabel(header)
    brand.setObjectName("workbenchBrand")
    brand.setAlignment(QtCore.Qt.AlignCenter)
    brand.setFixedSize(40, 40)
    logo_icon = window.windowIcon()
    if logo_icon.isNull():
        logo_icon = QtWidgets.QApplication.windowIcon()
    if logo_icon.isNull():
        package_root = Path(getattr(sys, "_MEIPASS", Path(__file__).resolve().parents[2]))
        logo_path = package_root / "images" / "61.ico"
        if logo_path.is_file():
            logo_icon = QtGui.QIcon(str(logo_path))
    if not logo_icon.isNull():
        brand.setPixmap(logo_icon.pixmap(40, 40))
    else:
        brand.setText("L5")
    row.addWidget(brand)

    heading = QtWidgets.QVBoxLayout()
    heading.setSpacing(2)
    title = QtWidgets.QLabel("Lucky5 工作台", header)
    title.setObjectName("workbenchTitle")
    subtitle = QtWidgets.QLabel("本地操作与运行状态", header)
    subtitle.setObjectName("workbenchSubtitle")
    heading.addWidget(title)
    heading.addWidget(subtitle)
    row.addLayout(heading)
    row.addStretch(1)

    local_betting_button = QtWidgets.QPushButton("切换到本地电脑下注", header)
    local_betting_button.setObjectName("localBettingButton")
    local_betting_button.setToolTip("沿用账号菜单中的本地下注切换流程")
    local_betting_button.setCursor(QtCore.Qt.PointingHandCursor)
    if callable(getattr(window, "enableLocalBetting", None)):
        local_betting_button.clicked.connect(window.enableLocalBetting)
    window.localBettingButton = local_betting_button
    window._local_betting_switch_pending = False
    row.addWidget(local_betting_button)

    status = QtWidgets.QLabel("本地客户端", header)
    status.setObjectName("workbenchStatus")
    window.workbenchStatusLabel = status
    row.addWidget(status)
    layout.insertWidget(0, header)

    window.horizontalLayout_12.setStretch(0, 0)
    window.horizontalLayout_12.setStretch(1, 1)
    window.verticalLayout_5.setSpacing(10)
    window.mainRight.setSpacing(10)
    window.verticalLayout_3.setSpacing(10)
    window.verticalLayout_4.setSpacing(10)
    window.verticalLayout_3.setContentsMargins(14, 14, 14, 12)
    window.verticalLayout_4.setContentsMargins(14, 14, 14, 12)
    window.horizontalLayout_browser.removeWidget(window.open_browser_checkbox)
    window.horizontalLayout_browser.setSpacing(8)
    window.chrome_radio.setMinimumWidth(82)
    window.firefox_radio.setMinimumWidth(82)
    for option in (window.chrome_radio, window.firefox_radio, window.open_browser_checkbox):
        option.setStyleSheet("color: #43546b; spacing: 7px; font-size: 10pt;")
    browser_row = window.verticalLayout.indexOf(window.horizontalLayout_browser)
    window.verticalLayout.insertWidget(browser_row + 1, window.open_browser_checkbox)
    window.verticalLayout.addStretch(1)
    window.verticalLayout_2.addStretch(1)
    window.category_combo.setMaximumWidth(92)
    window.queryHLayout.setSpacing(4)
    for group in (window.UserInfo, window.ProxyInfo, window.QueryGroup):
        group.setMinimumWidth(315)
        group.setMaximumWidth(350)
        group.setMinimumHeight(max(group.minimumHeight(), group.sizeHint().height()))
    tabs = QtWidgets.QTabWidget(window.centralwidget)
    tabs.setObjectName("accountTabs")
    tabs.setMinimumWidth(340)
    tabs.setMaximumWidth(370)
    for label, group in (("用户", window.UserInfo), ("代理", window.ProxyInfo),
                         ("查询", window.QueryGroup)):
        window.verticalLayout_5.removeWidget(group)
        group.setTitle("")
        group.setStyleSheet("QGroupBox { background: transparent; border: 0; margin: 0; padding: 0; }")
        tabs.addTab(group, label)
    window.verticalLayout_5.addWidget(tabs)
    window.period_val.setMinimumWidth(0)
    window.period_val.setMaximumWidth(70)
    for field in (window.username_val, window.pwd_val, window.balance,
                  window.token_val, window.expire_val,
                  window.agent_username_val, window.agent_password_val):
        field.setMaximumWidth(16777215)
        field.setSizePolicy(QtWidgets.QSizePolicy.Expanding, QtWidgets.QSizePolicy.Fixed)
    window.tip_msg.setReadOnly(True)
    window.tip_msg.setMinimumHeight(70)
    window.tip_msg.setMaximumHeight(88)
    window.tip_msg.setFont(QtGui.QFont(ui_font_family(platform.system()), 10))
    window.tip_msg.setPlaceholderText("等待同步开奖与投注记录…")
    window.tableWidget.setAlternatingRowColors(True)
    window.tableWidget.verticalHeader().hide()
    window.tableWidget.verticalHeader().setDefaultSectionSize(38)
    window.tableWidget.setShowGrid(False)
    window.tableWidget.setSelectionBehavior(QtWidgets.QAbstractItemView.SelectRows)
    window.tableWidget.setCornerButtonEnabled(False)
    window.tableWidget.setHorizontalScrollBarPolicy(QtCore.Qt.ScrollBarAsNeeded)
    window.tableWidget.setHorizontalScrollMode(QtWidgets.QAbstractItemView.ScrollPerPixel)
    window.tableWidget.setToolTip("记录表可横向滚动查看完整字段")
    header = window.tableWidget.horizontalHeader()
    header.setDefaultSectionSize(74)
    header.setMinimumSectionSize(50)
    header.setFixedHeight(42)
    for column, width in {
        0: 96,   # 期号
        1: 126,  # 实际投注
        2: 62,   # A 判断
        3: 62,   # B 判断
        4: 72,   # 投注结果
        5: 70,   # 投注金额
        6: 68,   # 中奖金额
        7: 54,   # 倍数
        8: 74,   # 利润
        9: 102,  # 开奖号码
        10: 70,  # 方案号
        11: 92,  # 方式
        12: 94,  # 策略动作
        13: 100, # 时间
    }.items():
        window.tableWidget.setColumnWidth(column, width)

    # Hide the legacy token row but retain token_val for internal API calls.
    token_layout = window.verticalLayout.indexOf(window.horizontalLayout_5)
    if token_layout >= 0:
        window.verticalLayout.removeItem(window.horizontalLayout_5)
    window.token_label.hide()
    window.token_val.hide()
    for button in (window.UserLoginBtn, window.AgentLoginBtn, window.search_lists):
        button.setProperty("role", "primary")
        button.style().unpolish(button)
        button.style().polish(button)
    window.search_lists.setMaximumSize(96, 44)

    # Keep existing account controls and betting behavior intact while giving
    # the right workspace a real overview and a dedicated history surface.
    main_right = window.mainRight
    main_right.removeItem(window.mainRight_top)
    main_right.removeWidget(window.tableWidget)
    main_right.removeItem(window.horizontalLayout_6)

    window.mainRight_top.removeWidget(window.tip_msg)
    window.mainRight_top.removeWidget(window.search_lists)
    window.search_lists.hide()  # No search handler is registered for this legacy button.
    window.pushButton_2.setText("清空日志")
    window.pushButton_2.clicked.connect(window.tip_msg.clear)

    workspace_tabs = QtWidgets.QTabWidget(window.centralwidget)
    workspace_tabs.setObjectName("workspaceTabs")
    overview_page = QtWidgets.QWidget(workspace_tabs)
    overview_layout = QtWidgets.QVBoxLayout(overview_page)
    overview_layout.setContentsMargins(18, 16, 18, 14)
    overview_layout.setSpacing(14)

    overview_title = QtWidgets.QLabel("运行概览", overview_page)
    overview_title.setObjectName("workspaceSectionTitle")
    overview_hint = QtWidgets.QLabel("账号状态、执行位置与当前任务", overview_page)
    overview_hint.setStyleSheet("color: #66778c; font-size: 9pt;")
    overview_layout.addWidget(overview_title)
    overview_layout.addWidget(overview_hint)

    summary = QtWidgets.QFrame(overview_page)
    summary.setObjectName("overviewSummary")
    summary_layout = QtWidgets.QHBoxLayout(summary)
    summary_layout.setContentsMargins(14, 12, 14, 12)
    summary_layout.setSpacing(18)
    fields = (
        ("当前账号", "overviewAccountValue"),
        ("下注位置", "overviewBettingModeValue"),
        ("盘口会话", "overviewSessionValue"),
        ("当前期号", "overviewPeriodValue"),
    )
    for index, (caption, attribute) in enumerate(fields):
        field = QtWidgets.QVBoxLayout()
        field.setSpacing(5)
        label = QtWidgets.QLabel(caption, summary)
        label.setObjectName("overviewFieldLabel")
        value = QtWidgets.QLabel(summary)
        value.setObjectName("overviewFieldValue")
        value.setMinimumWidth(0)
        value.setWordWrap(True)
        setattr(window, attribute, value)
        field.addWidget(label)
        field.addWidget(value)
        summary_layout.addLayout(field, 2 if index == 0 else 1)
        if index < len(fields) - 1:
            divider = QtWidgets.QFrame(summary)
            divider.setFrameShape(QtWidgets.QFrame.VLine)
            divider.setFrameShadow(QtWidgets.QFrame.Plain)
            divider.setStyleSheet("color: #dbe3ed;")
            summary_layout.addWidget(divider)
    overview_layout.addWidget(summary)

    log_heading = QtWidgets.QLabel("运行动态", overview_page)
    log_heading.setObjectName("workspaceSectionTitle")
    overview_layout.addWidget(log_heading)
    window.tip_msg.setMinimumHeight(150)
    window.tip_msg.setMaximumHeight(16777215)
    overview_layout.addWidget(window.tip_msg, 1)
    overview_layout.addLayout(window.horizontalLayout_6)
    workspace_tabs.addTab(overview_page, "工作台")

    history_page = QtWidgets.QWidget(workspace_tabs)
    history_layout = QtWidgets.QVBoxLayout(history_page)
    history_layout.setContentsMargins(12, 12, 12, 10)
    history_layout.setSpacing(8)
    history_title = QtWidgets.QLabel("投注记录", history_page)
    history_title.setObjectName("workspaceSectionTitle")
    history_hint = QtWidgets.QLabel("查看客户端已同步的投注记录；表格可横向滚动查看完整字段", history_page)
    history_hint.setStyleSheet("color: #66778c; font-size: 9pt;")
    history_layout.addWidget(history_title)
    history_layout.addWidget(history_hint)
    history_layout.addWidget(window.tableWidget, 1)
    workspace_tabs.addTab(history_page, "投注记录")

    main_right.addWidget(workspace_tabs)
    window.workspaceTabs = workspace_tabs
    refresh_workbench_overview(window)
    overview_timer = QtCore.QTimer(window)
    overview_timer.setInterval(1500)
    overview_timer.timeout.connect(lambda: refresh_workbench_overview(window))
    overview_timer.start()
    window._workbench_overview_timer = overview_timer
