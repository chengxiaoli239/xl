import unittest
from threading import Event
from types import SimpleNamespace
from unittest.mock import Mock, patch

from xy_client.services.systems_users import common
from xy_client.services.Lucky5.core.monitor_login import createMonitorBetLoginCheck


class MonitorBetLoginRequirementTest(unittest.TestCase):
    @patch.object(common.requests, 'post')
    def test_real_local_monitor_plan_requests_login(self, post):
        post.return_value = Mock(json=lambda: {'status': 200, 'required': True})

        required = common.getLocalMonitorBetLoginRequired('test-access-token')

        self.assertTrue(required)
        self.assertIn('/api/index/monitor-bet-login-required', post.call_args.args[0])
        self.assertEqual(post.call_args.kwargs['timeout'], 5)

    @patch.object(common.requests, 'post')
    def test_monitor_only_or_simulated_plan_does_not_request_login(self, post):
        post.return_value = Mock(json=lambda: {'status': 200, 'required': False})

        self.assertFalse(common.getLocalMonitorBetLoginRequired('test-access-token'))

    @patch.object(common.requests, 'post', side_effect=TimeoutError('offline'))
    def test_backend_probe_failure_does_not_trigger_login(self, _post):
        self.assertFalse(common.getLocalMonitorBetLoginRequired('test-access-token'))

    def test_missing_token_does_not_make_a_request(self):
        with patch.object(common.requests, 'post') as post:
            self.assertFalse(common.getLocalMonitorBetLoginRequired(''))
            post.assert_not_called()

    @patch('xy_client.services.Lucky5.core.monitor_login.getLocalMonitorBetLoginRequired', return_value=False)
    def test_monitor_only_and_simulated_plans_do_not_start_platform_login(self, check_required):
        window = SimpleNamespace(
            local_betting_enabled=True,
            is_need_login=0,
            is_logging_in=False,
            access_token='test-access-token',
            begin_login_guard=Mock(return_value=True),
        )

        createMonitorBetLoginCheck(window)()

        check_required.assert_called_once_with('test-access-token')
        window.begin_login_guard.assert_not_called()

    @patch('xy_client.services.Lucky5.core.monitor_login.getAccountByToken')
    @patch('xy_client.services.Lucky5.core.monitor_login.getLocalMonitorBetLoginRequired', return_value=True)
    def test_real_local_monitor_plan_triggers_login(self, check_required, get_account):
        login_finished = Event()
        get_account.return_value = {
            'status': 200,
            'data': {'account': 'demo', 'password': 'test-only'},
        }
        window = SimpleNamespace(
            local_betting_enabled=True,
            is_need_login=0,
            is_logging_in=False,
            access_token='test-access-token',
            begin_login_guard=Mock(return_value=True),
            smart_login_management=Mock(return_value=True),
            updateLoginStatus=Mock(side_effect=lambda status: login_finished.set()),
            finish_login_guard=Mock(),
        )

        createMonitorBetLoginCheck(window)()

        self.assertTrue(login_finished.wait(timeout=2))
        check_required.assert_called_once_with('test-access-token')
        get_account.assert_called_once_with('test-access-token')
        self.assertEqual(window.user_info['account'], 'demo')
        window.smart_login_management.assert_called_once_with(force_login=True)
        window.updateLoginStatus.assert_called_once_with(True)
        window.finish_login_guard.assert_called_once_with(login_type='user')

    @patch('xy_client.services.Lucky5.core.monitor_login.getLocalMonitorBetLoginRequired')
    def test_cloud_mode_does_not_use_local_auto_login(self, check_required):
        window = SimpleNamespace(local_betting_enabled=False, is_need_login=0)

        createMonitorBetLoginCheck(window)()

        check_required.assert_not_called()


if __name__ == '__main__':
    unittest.main()
