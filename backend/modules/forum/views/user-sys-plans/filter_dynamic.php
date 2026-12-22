<style>
input::placeholder {
    color: #999; /* 更改 placeholder 文字颜色 */
    opacity: 1;  /* 提高可见度 */
    font-weight: bold; /* 加粗文字 */
}

input {
    background-color: #f9f9f9; /* 改变输入框背景色 */
    border: 1px solid #ccc; /* 增加边框 */
}

input:focus {
    border-color: #66afe9; /* 获取焦点时的边框颜色 */
    outline: none; /* 去掉默认轮廓 */
}
.help-block{
    margin-bottom: -9px;
}
#filterDynamic1Content .dynamic-filter-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 245px), 1fr));
    gap: 6px 16px;
}
.dynamic-filter-grid > label {
    display: flex;
    align-items: flex-start;
    gap: 6px;
    margin: 0;
    overflow-wrap: anywhere;
}
.dynamic-filter-grid input[type="checkbox"] {
    flex: none;
}
.dynamic-filter-option {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 4px 6px;
    padding: 4px 6px;
    border: 2px solid transparent;
    border-radius: 5px;
}
.dynamic-filter-option .form-group {
    margin: 0;
}
.dynamic-filter-option.is-viewing {
    border-color: #1672bd;
    background: #e5f3ff;
    color: #13395b;
}
.dynamic-filter-option.is-viewing label {
    color: inherit;
}
.dynamic-filter-option.is-viewing .show-modal-btn {
    background: #155d96;
    border-color: #155d96;
    color: #fff;
}
</style>
<?php
use yii\helpers\Html;
use backend\service\numbers\DynamicFilterService;

$dynamics = array_column(DynamicFilterService::DYNAMIC_FILTER_TYPES, null, 'type');
?>
<!-- 动态过滤1 -->
<div class="row" style="border-width:2px;margin-top:3px;border-style:solid;border-color: #da4f49;">
    <div class="col-lg-10 col-xs-12">
        <button type="button" class="btn btn-default" id="toggleFilterDynamic1" aria-controls="filterDynamic1Content" aria-expanded="false">动态过滤1 <span class="glyphicon glyphicon-chevron-down"></span></button>
        <div id="filterDynamic1Content" style="display: none;">
            <?= $form->field($model, 'filter_dynamic_types')->checkboxList($filter_dynamic_typesArr, [
                'class' => 'dynamic-filter-grid',
                'separator' => "\n",
            ])->label('动态过滤1（1234分别代表：千百十个） <span id="tag_filter_dynamic_type" class="glyphicon glyphicon-comment"></span>') ?>
        </div>
    </div>
</div>

<!-- 动态过滤2 -->
<div class="row" style="border-width:2px;margin-top:3px;border-style:solid;border-color: #da4f49;">
    <div class="col-lg-10 col-xs-12">
        <button type="button" class="btn btn-default" id="toggleFilterDynamic2" aria-controls="filterDynamic2Content" aria-expanded="false">动态过滤2 <span class="glyphicon glyphicon-chevron-down"></span></button>
        <div id="filterDynamic2Content" style="display: none;">
            <label>动态过滤2（1234分别代表：千百十个）：</label>
            <?php foreach ($filter_dynamic_types2 as $key=>$value): ?>
                <?php $definition = $dynamics[$value['type']];
                $isPermutation = $definition['type'] === DynamicFilterService::RECENT_POSITION_PERMUTATIONS; ?>
                <?php if (empty($definition['playway']) || in_array($playway, $definition['playway'])): ?>
                    <div class="dynamic-filter-option">
                        <div style="margin-right: 2px;padding-top: 3px">
                            <?= $form->field($model, "filter_dynamic_types2[".$key."][type]")->checkbox([
                                'value'=>$value['type'],
                                'label' => $definition['label'],
                                'labelOptions' => [
                                    'style' => 'display:inline;',
                                    'title' => strip_tags($definition['desc']),
                                ],
                            ])->label(false) ?>
                        </div>
                        <input type="hidden" name="UserSysPlans[filter_dynamic_types2][<?= $key ?>][label]" value="<?= Html::encode($definition['label']) ?>">
                        <?php if ($isPermutation): ?>
                            <?= Html::dropDownList("UserSysPlans[filter_dynamic_types2][$key][params][mode]",
                                $value['params']['mode'] ?? 'exclude', ['exclude' => '过滤', 'include' => '取'], [
                                    'aria-label' => '全倒筛选方式',
                                    'style' => 'width:auto;min-width:58px;height:26px',
                                ]) ?>
                        <?php endif; ?>
                        <?php foreach ($definition['params'] as $param => $default): ?>
                            <?= Html::textInput("UserSysPlans[filter_dynamic_types2][$key][params][$param]", $value['params'][$param] ?? $default, [
                                'id' => 'input_'.$key.'_'.$param,
                                'placeholder' => $param,
                                'aria-label' => $definition['label'].' '.$param,
                                'data-filter-type' => (int)$definition['type'],
                                'data-filter-param' => $param,
                                'data-playway' => (int)$playway,
                                'style' => in_array($definition['type'], [30, DynamicFilterService::MATCH_HISTORICAL_POSITIONS], true) && $param === 'x'
                                    ? 'width: 15ch; max-width: 100%' : 'width: 40px',
                            ]) ?>
                            <?php if ((int)$definition['type'] === 30 && $param === 'x'): ?>
                                <span class="filter-position-error" aria-live="polite" style="display:none;color:#b42318;width:100%"></span>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <?php if ($isPermutation): ?>
                            <span class="permutation-error" aria-live="polite" style="display:none;color:#b42318;width:100%"></span>
                        <?php endif; ?>
                        <?php if (empty($definition['params'])): ?>
                            <input type="hidden" name="UserSysPlans[filter_dynamic_types2][<?= $key ?>][params][__empty]" value="">
                        <?php endif; ?>
                        <?php if ((int)$definition['type'] === DynamicFilterService::THREE_INDEFINITE_SINGLE_TRIGGER): ?>
                            <small style="width:100%;color:#555">x 为排名（0 表示任意排名），y 为遗漏期数。以此处 y 为准，仅随开奖自动触发，下一期只投一次，不支持“立即下注”。具体规则请点“查看”。</small>
                        <?php endif; ?>
                        <button type="button" class="btn btn-info btn-xs show-modal-btn"
                                aria-haspopup="dialog" aria-controls="dynamicModal"
                                data-label="<?= Html::encode($definition['label']) ?>"
                                data-desc="<?= Html::encode($definition['desc']) ?>"
                                data-img="<?= Html::encode($definition['img'] ?? '') ?>">查看</button>
                    </div>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<!-- 模态框 -->
<div class="modal fade" id="dynamicModal" tabindex="-1" role="dialog" aria-labelledby="dynamicModalLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
                <h4 class="modal-title" id="dynamicModalLabel">详情信息</h4>
            </div>
            <div class="modal-body">
                <!-- 动态填充内容 -->
                <p id="modalDynamicParams" hidden></p>
                <p id="modalDesc"></p>
                <img id="modalImage" src="" alt="详情图片" style="max-width: 100%; height: auto; display: none;">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">关闭</button>
            </div>
        </div>
    </div>
</div>

<!--提示框-start-->
<div class="modal fade" id="exampleModal_msg_filter_dynamic_type" tabindex="-1" role="dialog" aria-labelledby="ModalLabel" >
    <div class="modal-dialog modal-lg" role="document" style="width: 800px;margin: 100px auto;">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">×</span></button>
                <h4 class="modal-title" id="tip_msg_title">信息提示：</h4>
            </div>
            <div class="modal-body">
                <strong># 动态过滤类型说明：</strong>
                <pre><code id="rst_code">
<strong><font color="blue">1、1小1大，剔除前期号码至少2个上奖: </font></strong>01234上一个，56789上一个，上期开奖；3456，则剔除之后012789上两个，比如3478，5699这些都中奖，3458，3449不中奖
<strong><font color="blue">2、头尾去除期号最后两位相加：</font></strong>期号123，期号后两位相加：2+3=5，则：千位、个位排除5
<strong><font color="blue">3、头去除期号最后两位相加：</font></strong>期号123，期号后两位相加：2+3=5，则：千位排除5
<strong><font color="blue">4、尾去除期号最后两位相加：</font></strong>期号123，期号后两位相加：2+3=5，则：个位排除5
<strong><font color="blue">5、头尾相加不等于期号后两位相加：</font></strong>期号123，期号后两位相加：2+3=5，则：千位 + 个位不等于5、15
<strong><font color="blue">6、过滤前200期开过号码的全转(四定)：</font></strong>前两百期的号码，每一期全倒剔除掉
<strong><font color="blue">7、千十相加不等于期号后两位相加(四定)：</font></strong>期号123，期号后两位相加：2+3=5，则：千位 + 十位不等于5、15
<strong><font color="blue">8、随机9000组(四定)：</font></strong>随机生成9000组
<strong><font color="blue">9、过滤最近2880组(四定)：</font></strong>剔除刚开2880期号码，不够2880组往前搜集
<strong><font color="blue">10、过滤后4最近2880组(四定)：</font></strong>后四：百十个五，四个位置，剔除刚开2880期号码，不够2880组往前搜集
<strong><font color="blue">11、</font></strong>过滤最近1w期重复2次以上直码(四定)
<strong><font color="blue">12、过滤1235最近2880组(四定)：</font></strong>剔除1235位置刚开的2880期号码，不够2880组往前搜集，与第9个点类似，1235代表位置：千百十五
<strong><font color="blue">13、过滤1245最近2880组(四定)：</font></strong>剔除1245位置刚开的2880期号码，不够2880组往前搜集，与第9个点类似，1245代表位置：千百个五
<strong><font color="blue">14、过滤1345最近2880组(四定)：</font></strong>剔除1345位置刚开的2880期号码，不够2880组往前搜集，与第9个点类似，1345代表位置：千十个五
<strong><font color="blue">15、取前四最近8000组(四定)：</font></strong>取前四最近8000期开过的号码，不够往后搜集够8000组
<strong><font color="blue">16、取后四最近8000组(四定)：</font></strong>取前四（百十个五位置）最近8000期开过的号码，不够往后搜集够8000组
<strong><font color="blue">17、过滤两个位置一样的所有号码：</font></strong>比如开：3456，则：3499，3418，9056，5687两个位置与上期一致，不中奖
<strong><font color="blue">18、过滤1234最近2000组(四定)：</font></strong>前四位不够往后搜集，与第10点类似，1234代表：千百是个
<strong><font color="blue">19、过滤1235最近2000组(四定)：</font></strong>过滤掉最近2000期的号码，不够往后搜集，1235代表：千百十五
<strong><font color="blue">20、过滤1245最近2000组(四定)：</font></strong>过滤掉最近2000期的号码，不够往后搜集，1245代表：千百个五
<strong><font color="blue">21、过滤1345最近2000组(四定)：</font></strong>过滤掉最近2000期的号码，不够往后搜集，1345代表：千十个五
<strong><font color="blue">22、过滤前100期开过号码的全转(四定)：</font></strong>过滤掉前100期开过号码全转的直码
<strong><font color="blue">23、过滤前期同位置号码(四定6561组)：</font></strong>比如上期开：3456，则：千位不等于3、百位不等于4、十位不等于5、个不等于6
<strong><font color="blue">24、过滤期号尾号一致的1000组历史开奖号码：</font></strong>比如上期期号：288期，则历史开奖期号，288期、128期、108期、008期等最近的1000组直码都剔除
<strong><font color="blue">25、剔除前期号码至少1个上奖：</font></strong>上期开奖；3456，则剔除之后012789上一个，比如3458，5669这些都中奖，3455，3446不中奖
<strong><font color="blue">26、剔除前期号码至少2个上奖：</font></strong>上期开奖；3456，则剔除之后012789上两个，比如3478，5699这些都中奖，3458，3449不中奖
<strong><font color="blue">27、剔除前100期123位一致的直码：</font></strong>上期123位开奖；345X，则剔除之后，比如3458，3459这些都不中奖，3448，3445中奖
<strong><font color="blue">28、剔除前100期124位一致的直码：</font></strong>上期124开奖；34X5，则剔除之后，比如3485，3495这些都不中奖，3845，3285中奖
<strong><font color="blue">29、剔除前100期134位一致的直码：</font></strong>上期134开奖；3X45，则剔除之后，比如3845，3945这些都不中奖，3375，3935中奖
<strong><font color="blue">30、剔除前100期234位一致的直码：</font></strong>上期234开奖；X345，则剔除之后，比如8345，9345这些都不中奖，6245，9145中奖
<strong><font color="blue">31、剔除历史期号一致的号码全倒：</font></strong>历史所有期号一致的开奖号码对应的全倒号码剔除掉
<strong><font color="blue">32、过滤1235期号尾号一致1000组历史直码：</font></strong>过滤1235位历史所有期号尾号一致的1000组历史直码
<strong><font color="blue">33、过滤1245期号尾号一致1000组历史直码：</font></strong>过滤1245位历史所有期号尾号一致的1000组历史直码
<strong><font color="blue">34、过滤1345期号尾号一致1000组历史直码：</font></strong>过滤1345位历史所有期号尾号一致的1000组历史直码
<strong><font color="blue">35、过滤2345期号尾号一致1000组历史直码：</font></strong>过滤2345位历史所有期号尾号一致的1000组历史直码
<strong><font color="blue">36、过滤1234大小类型一致近2500组直码：</font></strong>过滤1234历史所有大小类型一致历史直码，开：1279=>两大两小， 只要是两大两小,不区分位置最近2500期内都会被过滤
<strong><font color="blue">37、过滤1234前期大小或单双类型分别都不一致号码：</font></strong>比如上期开：3637，则如果开：双单双双、大小大小  这种类型就不中奖，其它的就中奖
<strong><font color="blue">38、过滤1234最近两大两小1000组直码：</font></strong>比如上期开：固定每期过滤，最近开的两大两小1000组直码
<strong><font color="blue">39、过滤1234最近两单两双1000组直码：</font></strong>比如上期开：固定每期过滤，最近开的两单两双1000组直码
<strong><font color="blue">40、过滤1234最近两大两小200组直码：</font></strong>比如上期开：固定每期过滤，最近开的两大两小200组直码
<strong><font color="blue">41、过滤1234最近两单两双200组直码：</font></strong>比如上期开：固定每期过滤，最近开的两单两双200组直码
<strong><font color="blue">42、过滤1234最近两大两小500组直码：</font></strong>比如上期开：固定每期过滤，最近开的两大两小500组直码
<strong><font color="blue">43、过滤1234最近两单两双500组直码：</font></strong>比如上期开：固定每期过滤，最近开的两单两双500组直码
<strong><font color="blue">44、过滤1234最近500组直码：</font></strong>比如上期开：固定每期过滤，最近开的500组直码
<strong><font color="blue">45、过滤1234最近300组直码：</font></strong>比如上期开：固定每期过滤，最近开的300组直码
<strong><font color="blue">46、过滤1234最近50期全倒：</font></strong>最近50期开过的号码全倒，重复情况不够50期的往前继续搜集够50期
<strong><font color="blue">47、配数单双互排除及该位置号码：</font></strong>比如开：1234，则配数除：千024681、百135792、十024683、个135794
                </code></pre>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">取消</button>
                <button type="button" class="btn btn-primary" data-dismiss="modal" data-type="" id="confirm_ms">确定</button>
            </div>
        </div>
    </div>
</div>
<script>
$(function () {
    $('#toggleFilterDynamic1, #toggleFilterDynamic2').each(function () {
        var button = $(this);
        var panel = $('#' + button.attr('aria-controls'));

        function setExpanded(expanded, animate) {
            button.attr('aria-expanded', String(expanded));
            button.find('.glyphicon')
                .toggleClass('glyphicon-chevron-down', !expanded)
                .toggleClass('glyphicon-chevron-up', expanded);
            panel.stop(true, true);
            if (animate) {
                panel[expanded ? 'slideDown' : 'slideUp']('fast');
            } else {
                panel.toggle(expanded);
            }
        }

        setExpanded(panel.find('input[type="checkbox"]:checked').length > 0, false);
        button.on('click', function () {
            setExpanded(button.attr('aria-expanded') !== 'true', true);
        });
    });

    // 动态过滤类型说明弹窗
    $('#tag_filter_dynamic_type').click(function () {
        $('#exampleModal_msg_filter_dynamic_type').modal('show');
    });

    // "查看详情"按钮 - 弹窗展示过滤类型说明
    var selectedOption = $();
    var modal = $('#dynamicModal');
    $('#filterDynamic2Content .show-modal-btn').on('click', function () {
        var button = $(this);
        var imgUrl = button.attr('data-img');
        selectedOption.removeClass('is-viewing');
        selectedOption = button.closest('.dynamic-filter-option').addClass('is-viewing');
        var params = selectedOption.find('input[type="text"]').map(function () {
            var value = $(this).val().trim();
            return value ? this.placeholder + '=' + value : null;
        }).get();

        $('#dynamicModalLabel').text(button.attr('data-label'));
        $('#modalDynamicParams').text(params.join(' · ')).prop('hidden', params.length === 0);
        $('#modalDesc').html(button.attr('data-desc'));
        if (imgUrl) {
            $('#modalImage').attr('src', imgUrl).show();
        } else {
            $('#modalImage').hide();
        }
        modal.modal('show');
    });

    $('#filterDynamic2Content [data-filter-type="<?= DynamicFilterService::RECENT_POSITION_PERMUTATIONS ?>"][data-filter-param="x"]').each(function () {
        var x = $(this);
        var option = x.closest('.dynamic-filter-option');
        var y = option.find('[data-filter-param="y"]');
        var checkbox = option.find('input[type="checkbox"]');
        function validatePermutation() {
            var positions = x.val().replace(/，/g, ',');
            if (positions !== x.val()) {
                x.val(positions);
            }
            var enabled = checkbox.is(':checked');
            var valid = positions.split(',').every(function (group) {
                group = group.trim();
                return /^[1-5]{1,4}$/.test(group) && !/(.).*\1/.test(group);
            });
            var xError = enabled && !valid ? '位置从 1–5 中选 1–4 个，不可重复。多组用逗号分隔，不能用顿号。' : '';
            var yError = enabled && !/^(?:[1-9][0-9]{0,3}|10000)$/.test(y.val().trim()) ? '期数请输入 1–10000 的整数。' : '';
            x[0].setCustomValidity(xError);
            y[0].setCustomValidity(yError);
            option.find('.permutation-error').text(xError || yError).toggle(!!(xError || yError));
        }
        option.on('input change', 'input', validatePermutation);
        validatePermutation();
    });

    function validateRecentPositionInput(input) {
        var field = $(input);
        if (parseInt(field.attr('data-filter-type'), 10) !== 30) {
            return true;
        }
        var option = field.closest('.dynamic-filter-option');
        var enabled = option.find('input[type="checkbox"]').is(':checked');
        var value = field.val();
        if (value.indexOf('，') !== -1) {
            var cursor = input.selectionStart;
            value = value.replace(/，/g, ',');
            field.val(value);
            input.setSelectionRange(Math.min(cursor, value.length), Math.min(cursor, value.length));
        }

        var playway = parseInt(field.attr('data-playway'), 10);
        var positionCount = playway + 1;
        var maximumPosition = playway === 3 ? 5 : 4;
        var groups = value.split(',');
        var valid = groups.length > 0 && groups.every(function (group) {
            group = group.trim();
            return group.length === positionCount
                && new RegExp('^[1-' + maximumPosition + ']{' + positionCount + '}$').test(group)
                && new Set(group).size === positionCount;
        });
        var message = '';
        if (!valid && (enabled || value.trim() !== '')) {
            message = value.indexOf('、') !== -1
                ? '位置之间请用逗号分隔，中文顿号“、”不支持。中文逗号“，”会自动转换。'
                : '位置组合格式不正确，每组需填' + positionCount + '个不重复的位置，例如' + (positionCount === 4 ? '1345,2345' : '123') + '。';
        }
        field[0].setCustomValidity(enabled ? message : '');
        option.find('.filter-position-error').text(message).toggle(!!message);
        return valid;
    }

    $('#filterDynamic2Content input[type="text"][data-filter-type="30"][data-filter-param="x"]').on('input change', function () {
        validateRecentPositionInput(this);
    });
    $('#filterDynamic2Content input[type="checkbox"]').on('change', function () {
        $(this).closest('.dynamic-filter-option').find('input[type="text"][data-filter-type="30"][data-filter-param="x"]').each(function () {
            validateRecentPositionInput(this);
        });
    });
    $('#filterDynamic2Content input[type="text"][data-filter-type="30"][data-filter-param="x"]').each(function () {
        validateRecentPositionInput(this);
    });
    $('#filterDynamic2Content').closest('form').on('submit', function (event) {
        var invalid = false;
        $('#filterDynamic2Content input[type="text"][data-filter-type="30"][data-filter-param="x"]').each(function () {
            var field = $(this);
            if (field.closest('.dynamic-filter-option').find('input[type="checkbox"]').is(':checked')
                && !validateRecentPositionInput(this)) {
                invalid = true;
            }
        });
        if (invalid) {
            event.preventDefault();
            $('#filterDynamic2Content input[type="text"][data-filter-type="30"][data-filter-param="x"]').filter(function () {
                return !this.checkValidity();
            }).first().trigger('focus')[0].reportValidity();
        }
    });
    modal.on('hidden.bs.modal', function () {
        selectedOption.removeClass('is-viewing').find('.show-modal-btn').trigger('focus');
        selectedOption = $();
    });
});
</script>
