import ast
import contextlib
import io
import sys
import traceback
import types
import unittest
from pathlib import Path
from unittest.mock import Mock, patch


CLIENT_ENTRY = Path(__file__).resolve().parents[1] / "xy_client" / "LuckyClientOP.py"


def load_start_automation_tasks():
    tree = ast.parse(CLIENT_ENTRY.read_text(encoding="utf-8"))
    main_window = next(
        node for node in tree.body if isinstance(node, ast.ClassDef) and node.name == "MainWindow"
    )
    method = next(
        node
        for node in main_window.body
        if isinstance(node, ast.FunctionDef) and node.name == "start_automation_tasks"
    )
    module = ast.fix_missing_locations(ast.Module(body=[method], type_ignores=[]))

    threading_stub = types.ModuleType("threading")
    threading_stub.Thread = Mock()
    module_stubs = {
        "xy_client": types.ModuleType("xy_client"),
        "xy_client.services": types.ModuleType("xy_client.services"),
        "xy_client.services.MyThreading": types.ModuleType("xy_client.services.MyThreading"),
        "xy_client.services.Lucky5": types.ModuleType("xy_client.services.Lucky5"),
    }
    for name in ("xy_client", "xy_client.services", "xy_client.services.Lucky5"):
        module_stubs[name].__path__ = []
    module_stubs["xy_client.services.MyThreading"].MyThreadingTimer = object()
    lucky_stub = types.SimpleNamespace(betTasksTimer=Mock())
    module_stubs["xy_client.services.Lucky5"].Lucky = lucky_stub
    namespace = {
        "threading": threading_stub,
        "traceback": traceback,
        "ENABLE_DETAILED_LOGS": False,
    }
    with patch.dict(sys.modules, module_stubs):
        exec(compile(module, str(CLIENT_ENTRY), "exec"), namespace)
    return namespace["start_automation_tasks"], threading_stub, module_stubs


class StartAutomationTasksScopeTest(unittest.TestCase):
    def test_background_mode_can_start_thread_after_successful_login(self):
        method, threading_stub, modules = load_start_automation_tasks()
        fake_thread = Mock()
        threading_stub.Thread.return_value = fake_thread
        window = types.SimpleNamespace(
            _tasks_started=False,
            getRuntimeMode=lambda: "background",
        )

        with patch.dict(sys.modules, modules):
            method(window)

        self.assertTrue(window._tasks_started)
        threading_stub.Thread.assert_called_once_with(
            target=modules["xy_client.services.Lucky5"].Lucky.betTasksTimer,
            args=(window, 1),
            daemon=True,
        )
        fake_thread.start.assert_called_once_with()

    def test_outer_error_handler_keeps_global_traceback_available(self):
        method, _threading_stub, modules = load_start_automation_tasks()
        window = types.SimpleNamespace(
            _tasks_started=False,
            getRuntimeMode=Mock(side_effect=RuntimeError("simulated startup error")),
        )
        error_output = io.StringIO()

        with patch.dict(sys.modules, modules), contextlib.redirect_stderr(error_output):
            method(window)

        self.assertIn("simulated startup error", error_output.getvalue())
        self.assertNotIn("UnboundLocalError", error_output.getvalue())


if __name__ == "__main__":
    unittest.main()
