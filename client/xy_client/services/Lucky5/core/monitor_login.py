from threading import Thread

from xy_client.services.systems_users.common import (
    getAccountByToken,
    getLocalMonitorBetLoginRequired,
)


def createMonitorBetLoginCheck(mainWindow):
    """Log in locally only when a real number-monitor bet plan needs the platform."""
    def check_login_requirement():
        if not getattr(mainWindow, 'local_betting_enabled', False):
            return
        if getattr(mainWindow, 'is_need_login', 0) == 1 or getattr(mainWindow, 'is_logging_in', False):
            return

        try:
            if not getLocalMonitorBetLoginRequired(getattr(mainWindow, 'access_token', '')):
                return
            account_info = getAccountByToken(getattr(mainWindow, 'access_token', ''))
            if not isinstance(account_info, dict) or account_info.get('status') != 200:
                return
            user_info = account_info.get('data')
            if not isinstance(user_info, dict) or not user_info.get('account') or not user_info.get('password'):
                return
            mainWindow.user_info = user_info
        except Exception as exc:
            print(f"号码监控登录状态检查失败: {exc}")
            return

        if not mainWindow.begin_login_guard(login_type='user'):
            return

        def login_for_real_monitor_bet():
            try:
                login_success = mainWindow.smart_login_management(force_login=True)
                mainWindow.updateLoginStatus(bool(login_success))
            except Exception as exc:
                print(f"号码监控真实投注自动登录失败: {exc}")
                try:
                    mainWindow.updateLoginStatus(False)
                except Exception:
                    pass
            finally:
                mainWindow.finish_login_guard(login_type='user')

        Thread(target=login_for_real_monitor_bet, daemon=True).start()

    return check_login_requirement
