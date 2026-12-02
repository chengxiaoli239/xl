"""Pure helpers for fitting the desktop client into the current screen."""


def ui_font_family(system_name):
    """Choose a Chinese-capable font commonly available on each desktop OS."""
    if system_name == "Windows":
        return "Microsoft YaHei"
    if system_name == "Darwin":
        return "PingFang SC"
    return "Noto Sans CJK SC"


def fit_main_window_size(
    available_width,
    available_height,
    desired_width=1360,
    desired_height=860,
    minimum_width=1024,
    minimum_height=700,
    horizontal_margin=32,
    vertical_margin=72,
    hard_minimum_width=480,
    hard_minimum_height=360,
):
    """Return a preferred and minimum window size that fits available screen space."""
    max_width = max(hard_minimum_width, int(available_width) - horizontal_margin)
    max_height = max(hard_minimum_height, int(available_height) - vertical_margin)
    width = min(int(desired_width), max_width)
    height = min(int(desired_height), max_height)
    return {
        "width": width,
        "height": height,
        "minimum_width": min(int(minimum_width), width),
        "minimum_height": min(int(minimum_height), height),
    }
