<?php
namespace backend\service\numbers;

use backend\models\Num4Type;
use backend\service\BaseService;
use common\service\cache\CacheKeyService;
use common\service\ssc\QihaoService;
use common\tools\Tool_Common;
use yii\helpers\ArrayHelper;
use yii\helpers\Json;

class DynamicFilterService extends BaseService {

    const MATCH_HISTORICAL_POSITIONS = 51;
    const EXCLUDE_PREVIOUS_PAIRS = 52;
    const THREE_INDEFINITE_SINGLE_TRIGGER = 53;
    const RECENT_POSITION_PERMUTATIONS = 54;

    # 动态过滤2
    const DYNAMIC_FILTER_TYPES = [
        ['type'=>1, 'label'=>'两合上1', 'params'=>['x'=>''], 'desc'=>'先勾选左侧“两合上1”复选框启用筛选；仅填写x不会生效。筛选逐组检查待投注号码，不读取上期开奖。x填写要命中的数字，例如x:0258。满足以下任一条件就保留该组号码：①任一位置的数字是0、2、5或8；②任意两位数字相加，结果是0、2、5、8、10、12、15或18。例：2580因位置数字命中而保留；1133因两个1相加等于2而保留；3333的位置数字都不在x中，且任意两位之和都是6，因此过滤掉。数字出现一次或多次都算命中。计划选择反买时，系统会在此筛选结果上取反向号码。', 'playway'=>[2, 3]],
        ['type'=>2, 'label'=>'过滤近x天直码', 'params'=>['x'=>''], 'desc'=>'过滤近(x)7天的直码', 'playway'=>[2, 3]],
        ['type'=>3, 'label'=>'x(1234)位近y个码最多上z个', 'params'=>['x'=>'', 'y'=>'', 'z'=>''], 'desc'=>'x(1234)位近y个码最多上z个', 'playway'=>[1, 2, 3]],
        ['type'=>4, 'label'=>'定x位号码y对应位置最少上z个', 'params'=>['x'=>'', 'y'=>'', 'z'=>''], 'desc'=>'定x位号码y对应位置最少上z个', 'playway'=>[1, 2, 3]],
        ['type'=>5, 'label'=>'过滤1234最近x期开过号码全转', 'params'=>['x'=>''], 'desc'=>'过滤1234最近x期开过号码全转', 'playway'=>[3]],
        ['type'=>6, 'label'=>'过滤1234前第x期同位置号码(6561组)', 'params'=>['x'=>''], 'desc'=>'比如x:1，则往上数1期，假如往上第x开：2473，则：第1位2、第2位过滤4、第3位过滤7、第4位过滤3，最终结果6561组号码', 'playway'=>[3]],
        ['type'=>7, 'label'=>'过滤1234最近x期开过号码全转', 'params'=>['x'=>''], 'desc'=>'过滤1234最近x期开过号码全转', 'playway'=>[1,2]],
        ['type'=>8, 'label'=>'过滤1234前第x-y期同位置号码', 'params'=>['x'=>'', 'y'=>''], 'desc'=>'过滤1234前第x-y期同位置号码', 'playway'=>[3]],
        ['type'=>9, 'label'=>'定位x或定位y,合分为z', 'params'=>['x'=>'', 'y'=>'', 'z'=>''], 'desc'=>"<br>比如：x:13、y:24、z:45678 <br>则第1位+第3位合分 或 第2位+第4位的合分，只要有一个合分为：45678就中", 'playway'=>[3]],
        ['type'=>10, 'label'=>'定位x或定位y,合分为z', 'params'=>['x'=>'', 'y'=>'', 'z'=>''], 'desc'=>"<br>比如：x:13、y:24、z:45678 <br>则第1位+第3位合分 或 第2位+第4位的合分，只要有一个合分为：45678就中", 'playway'=>[3]],

        ['type'=>11, 'label'=>'x位过滤上上期y位+上期z位合数', 'params'=>['x'=>'', 'y'=>'', 'z'=>''], 'desc'=>'1位过滤上上期3位+上期的4位合数', 'playway'=>[3], 'img'=>'/statics/img/dynamic_filter/11.jpg'],
        ['type'=>13, 'label'=>'x位过滤上上期y位+上期z位合数', 'params'=>['x'=>'', 'y'=>'', 'z'=>''], 'desc'=>'1位过滤上上期3位+上期的4位合数', 'playway'=>[3], 'img'=>'/statics/img/dynamic_filter/11.jpg'],
        ['type'=>12, 'label'=>'(x位+上期y位)!=(上上期z位+上期h位)合数', 'params'=>['x'=>'', 'y'=>'', 'z'=>'', 'h'=>''], 'desc'=>'(x位+上期y位)!=(上上期z位+上期h位)合数', 'playway'=>[3], 'img'=>'/statics/img/dynamic_filter/12.png'],
        ['type'=>14, 'label'=>'(x位+上期y位)!=(上上期z位+上期h位)合数', 'params'=>['x'=>'', 'y'=>'', 'z'=>'', 'h'=>''], 'desc'=>'(x位+上期y位)!=(上上期z位+上期h位)合数', 'playway'=>[3], 'img'=>'/statics/img/dynamic_filter/12.png'],

        ['type'=>15, 'label'=>'定位x排除位置对应对数', 'params'=>['x'=>''], 'desc'=>"定位x排除位置对应对数，比如x：123，上期开：7849。 <br>1、则1位排除2、2位排除3，3位排除9", 'playway'=>[2,3], 'is_show'=>1],
        ['type'=>16, 'label'=>'定位x排除位置对数与对数值合分', 'params'=>['x'=>''], 'desc'=>"定位x排除位置合分以及对数值合分，比如x：123，上期开：7849。 <br>1、123位合分为9(7+8+4=19)，则123位过滤合分：4和9", 'playway'=>[2,3], 'is_show'=>1],
        ['type'=>17, 'label'=>'x位合数不等于上期y位合数', 'params'=>['x'=>'','y'=>''], 'desc'=>"x位合数不等于上期y位合数，<br>1、比如x：23，y：23，上期开：1478(4+7)=11合数为1，则23位过滤合数：1和11<br>2、其中x、y都可以随意搭配，比如：x:13、y:234或x:13、y:24", 'playway'=>[2,3], 'is_show'=>1, 'img'=>'/statics/img/dynamic_filter/17.png'],
        ['type'=>18, 'label'=>'x位合数不等于上期y位合数', 'params'=>['x'=>'','y'=>''], 'desc'=>"x位合数不等于上期y位合数，<br>1、比如x：23，y：23，上期开：1478(4+7)=11合数为1，则23位过滤合数：1和11<br>2、其中x、y都可以随意搭配，比如：x:13、y:234或x:13、y:24", 'playway'=>[2,3], 'is_show'=>1, 'img'=>'/statics/img/dynamic_filter/17.png'],
        ['type'=>19, 'label'=>'定位x或定位y或定位k,合分为z', 'params'=>['x'=>'', 'y'=>'', 'k'=>'', 'z'=>''], 'desc'=>"<br>比如：x:13、y:24、j:34、z:45678 <br>则(第1位+第3位合分)或(第2位+第4位的合分)或(第3位+第4位的合分)，只要有一个合分为：45678就中 <br>x、y、k可以只填其中两个或三个一起填", 'playway'=>[3]],
        ['type'=>20, 'label'=>'定位x或定位y或定位k,合分为z', 'params'=>['x'=>'', 'y'=>'', 'k'=>'', 'z'=>''], 'desc'=>"<br>比如：x:13、y:24、j:34、z:45678 <br>则(第1位+第3位合分)或(第2位+第4位的合分)或(第3位+第4位的合分)，只要有一个合分为：45678就中 <br>x、y、k可以只填其中两个或三个一起填", 'playway'=>[3]],
        ['type'=>25, 'label'=>'定位x或定位y或定位k,合分为z', 'params'=>['x'=>'', 'y'=>'', 'k'=>'', 'z'=>''], 'desc'=>"<br>比如：x:13、y:24、j:34、z:45678 <br>则(第1位+第3位合分)或(第2位+第4位的合分)或(第3位+第4位的合分)，只要有一个合分为：45678就中 <br>x、y、k可以只填其中两个或三个一起填", 'playway'=>[3]],
        ['type'=>26, 'label'=>'定位x或定位y或定位k,合分为z', 'params'=>['x'=>'', 'y'=>'', 'k'=>'', 'z'=>''], 'desc'=>"<br>比如：x:13、y:24、j:34、z:45678 <br>则(第1位+第3位合分)或(第2位+第4位的合分)或(第3位+第4位的合分)，只要有一个合分为：45678就中 <br>x、y、k可以只填其中两个或三个一起填", 'playway'=>[3]],
        ['type'=>21, 'label'=>'过滤同时x个位置配数单双互排及该位置号码', 'params'=>['x'=>''], 'desc'=>'过滤同时存在x个配数单双互排除及该位置号码', 'playway'=>[3]],
        ['type'=>22, 'label'=>'x个位置配数单双互排及该位置号码上奖', 'params'=>['x'=>''], 'desc'=>"同时存在x个位置配数单双互排除及该位置号码则中奖，比如开：2345，x:1，则下一把：<br>第1位开135792<br>第2位开024683<br>第3位开135794<br>第4位开024685<br>以上只要有一个位置中就算中，如x:2，则需要2个位置中才算中，以此类推", 'playway'=>[3]],
        ['type'=>23, 'label'=>'x位或y位或z位上n配数单双互排及该位置号码则中', 'params'=>['x'=>'', 'y'=>'', 'z'=>'', 'n'=>''], 'desc'=>"配数单双互排及该位置号码，意思是：比如5，则对应的是024685，比如开：2345，x:123、y:234， n：2则下一把：<br>1、第123位或234位，其中只要某个位置组合出现2个对应的号码则中奖<br>2、其中x、y、z可以只填其中一个或多个", 'playway'=>[3]],
        ['type'=>24, 'label'=>'x位或y位或z位上n配数单双互排及该位置号码则不中', 'params'=>['x'=>'', 'y'=>'', 'z'=>'', 'n'=>''], 'desc'=>"配数单双互排及该位置号码，意思是：比如5，则对应的是024685，比如开：2345，x:123、y:234， n：2则下一把：<br>1、第123位或234位，其中只要某个位置组合出现2个对应的号码则中奖<br>2、其中x、y、z可以只填其中一个或多个", 'playway'=>[3]],
        ['type'=>28, 'label'=>'x位或y位或z位上n配数大小互排及该位置号码则中', 'params'=>['x'=>'', 'y'=>'', 'z'=>'', 'n'=>''], 'desc'=>"配数大小互排及该位置号码，意思是：比如3，则对应的是567893，比如开：2345，x:123、y:234， n：2则下一把：<br>1、第123位或234位，其中只要某个位置组合出现2个对应的号码则中奖<br>2、其中x、y、z可以只填其中一个或多个", 'playway'=>[3]],
        ['type'=>29, 'label'=>'x位或y位或z位上n配数大小互排及该位置号码则不中', 'params'=>['x'=>'', 'y'=>'', 'z'=>'', 'n'=>''], 'desc'=>"配数大小互排及该位置号码，意思是：比如3，则对应的是567893，比如开：2345，x:123、y:234， n：2则下一把：<br>1、第123位或234位，其中只要某个位置组合出现2个对应的号码则中奖<br>2、其中x、y、z可以只填其中一个或多个", 'playway'=>[3]],
        ['type'=>27, 'label'=>'排除x位最近n个码的复试', 'params'=>['x'=>'', 'n'=>''], 'desc'=>"排除x位最近n个码的复试：<br>x:1，n:6，则千位取最近6个号码的复试号码过滤掉<br>x:12，n:6，则千位和百位各取最近6个号码的复试号码过滤掉", 'playway'=>[3]],
        ['type'=>30, 'label'=>'过滤x位最新y期直码', 'params'=>['x'=>'', 'y'=>''], 'desc'=>"过滤指定位置组合最近y期出现过的直码，多个位置组合用逗号分隔。四定示例：开奖号45936，x=1345会按第1、3、4、5位组成4936，x=2345会组成5936；x=1345,2345、y=100表示取最近100期中这两种位置组合出现过的四位直码并过滤。四定位每组填4个不重复的位置（1–5），三定位每组填3个位置。", 'playway'=>[1, 2, 3]],
        ['type'=>31, 'label'=>'x上期开奖号码每个位置对数的全倒', 'params'=>['x'=>''], 'desc'=>"[x:1取2除]上期开奖的号码每个位置变成对数后全倒：<br>1、对数为：0-5 1-6 2-7 3-8 4-9（相减为5）<br>2、例如上期开：1234，则生成：6234、1734、1284、1239的全倒组合<br>3、最终去重后得到过滤号码", 'playway'=>[1, 2, 3]],
        ['type'=>32, 'label'=>'相邻两个相加合分有且只有x个相等', 'params'=>['x'=>''], 'desc'=>"相邻位置相加的合分与上期相邻位置相加的合分比较，有且只有x个相等<br>1、合分计算：如4+8=12，合分为2和12（个位数和十位数）<br>2、x范围：0~3，表示相等的个数", 'playway'=>[1, 2, 3]],
        ['type'=>33, 'label'=>'相邻两个相加合分至少只有x个相等', 'params'=>['x'=>''], 'desc'=>"相邻位置相加的合分与上期相邻位置相加的合分比较，至少有x个相等<br>1、合分计算：如4+8=12，合分为2和12（个位数和十位数）<br>2、x范围：0~3，表示至少相等的个数", 'playway'=>[1, 2, 3]],
        ['type'=>34, 'label'=>'过滤上x期的和值', 'params'=>['x'=>''], 'desc'=>"过滤上x期的和值，其中x=1则过滤上期的和值，x=2则过滤上上期的和值<br>例如：x=1，上期和值为15，则过滤掉所有和值为15的四定号码", 'playway'=>[3]],
        ['type'=>35, 'label'=>'同位置最近1:x个|2:y个|3:z个|4:n个号码复试排除', 'params'=>['x'=>'', 'y'=>'', 'z'=>'', 'n'=>''], 'desc'=>"排除千百十个位：x、y、z、n个号码的所有复试组合。参数分别为千x、百y、十z、个n。", 'playway'=>[3]],
        ['type'=>36, 'label'=>'指定位置排除期号尾号', 'params'=>['x'=>''], 'desc'=>"指定位置排除期号尾号，比如x：12，期号：250727003，则第1位和第2位排除号码3<br>1、x可以灵活组合位置，如：1234、234、134等<br>2、1234分别代表千百十个位", 'playway'=>[1, 2, 3]],
        ['type'=>37, 'label'=>'指定位置合分不等于上期对应位置合分', 'params'=>['x'=>''], 'desc'=>"指定位置合分不等于上期对应位置合分，比如x：234，上期开：9843，则234位合分：8+4+3=15，过滤：5、15、25、35<br>1、x可以灵活组合位置，如：1234、234、134等<br>2、1234分别代表千百十个位<br>3、过滤和值会根据位置数量自动调整", 'playway'=>[1, 2, 3]],
        ['type'=>38, 'label'=>'筛选昨天早8点到今天凌晨5点重复x次或x次以上的号码全倒', 'params'=>['x'=>''], 'desc'=>"主要为幸运五(lottery_type=8)，筛选昨天早8点到今天凌晨5点重复x次或x次以上的号码，这些号码来全倒，主要为4定号码", 'playway'=>[3], 'lottery_type'=>[8]],
        ['type'=>39, 'label'=>'过滤x范围直码', 'params'=>['x'=>''], 'desc'=>"过滤指定期数范围的直码：<br>1、支持格式：1-2;4~6 则过滤前1、2、4、5、6期的直码<br>2、支持格式：1-100 或 1~100，则过滤最近100期的直码<br>3、支持混合格式：1,2;4~6;10-15，则过滤前1、2、4、5、6、10、11、12、13、14、15期的直码<br>4、格式说明：用分号(;)分隔不同范围，用逗号(,)分隔单个期数，用横线(-)或波浪号(~)表示连续范围", 'playway'=>[1, 2, 3]],
        ['type'=>40, 'label'=>'随机x组号码', 'params'=>['x'=>''], 'desc'=>"随机选择x组号码（主要针对四定）：<br>1、x可以填写任意数字，如：9000、5000、10000等<br>2、系统会从所有符合条件的号码中随机选择x组<br>3、如果x大于总号码数，则返回所有号码", 'playway'=>[1, 2, 3]],
        ['type'=>41, 'label'=>'随机位置号码个数', 'params'=>['x'=>'', 'y'=>'', 'z'=>'', 'h'=>''], 'desc'=>"随机指定位置号码个数：<br>1、x：位置1（千位）随机号码个数<br>2、y：位置2（百位）随机号码个数<br>3、z：位置3（十位）随机号码个数<br>4、h：位置4（个位）随机号码个数<br>5、例如：x:9、y:8、z:9、h:7，则千位随机9个数、百位随机8个数、十位随机9个数、个位随机7个数，生成所有组合", 'playway'=>[1, 2, 3]],
        ['type'=>42, 'label'=>'两数分离', 'params'=>['x'=>''], 'desc'=>"两数不能同时上奖：<br>1、x:1 和值两数分离—上期开奖和值的两位数字不能同时上奖，如开5916和值21，则下一把2、1不能同时上奖<br>2、x:2 期号尾号最后两位不能同时上奖，如期号20260203123，最后两位2、3不能同时上奖", 'playway'=>[1, 2, 3]],
        ['type'=>43, 'label'=>'取x位最近n个号码复式', 'params'=>['x'=>'', 'n'=>''], 'desc'=>"与「排除x位最近n个码的复试」相反，只保留落在该复式内的号码（逻辑对应类型27未填k时的复式池）：<br>1、x:1，n:6，则千位取最近6个开奖数字组成复式池，只保留四位数字均在该池内的号码<br>2、x:12，n:6，则保留「满足千位池复式」或「满足百位池复式」的号码（并集）", 'playway'=>[3]],
        ['type'=>44, 'label'=>'取x位各取最近y个号码复式', 'params'=>['x'=>'', 'y'=>''], 'desc'=>"二、三、四定：x填实际投注位置，可填1、24、1234等；每位独立取该位最近y个不同数字，只保留对应位置在各自号码池中的组合。例：x:24、y:9，百位和个位各取最近9个码；若要各取8个，填y:8。<br>二、三定请先勾选上方定X位置；填在定X位置的x不参与过滤。<br>二定旧配置若x仅填一个位置且明确勾选两个定X位置，仍沿用该位号码池同时用于两个非X投注位，例如x:1、y:8得64组。", 'playway'=>[1, 2, 3]],
        ['type'=>45, 'label'=>'上期x位定位合分排除', 'params'=>['x'=>''], 'desc'=>"自动过滤上期指定位置的定位合分，比如x:14，上期开2347，则第1位+第4位合分为9，下期过滤14位定位合分9，最终14位定位合分保留012345678", 'playway'=>[1, 2, 3]],
        ['type'=>46, 'label'=>'取当前遗漏最大前x个三字复式', 'params'=>['x'=>''], 'desc'=>'按最近500期的当前遗漏从大到小取前x个三字复式，仅保留四个位置都落在其中一组三字复式内的四定位号码；x最大120。', 'playway'=>[3]],
        ['type'=>47, 'label'=>'x位各取或排除最近y个号码', 'params'=>['x'=>'', 'y'=>'', 'z'=>'1'], 'desc'=>'x填千百十个位的任意组合（1-4），y填1-9个最近出现的不同数字；z=1只取这些数字，z=2排除这些数字，省略z默认取。每个非X投注位独立计算，例如x:1234、y:3、z:2，四定保留7×7×7×7组；三定保留7×7×7组。二/三定请先勾选定X位置。', 'playway'=>[1, 2, 3]],
        ['type'=>48, 'label'=>'过滤最近x期直码', 'params'=>['x'=>''], 'desc'=>'按当前玩法过滤最近x期开奖中的直码；二定、三定、四定均按现有玩法号码格式匹配。', 'playway'=>[2, 3]],
        ['type'=>49, 'label'=>'按上期号码类型过滤', 'params'=>[], 'desc'=>'根据上期开奖每一位的号码类型生成号码池，并逐位筛选。例：上期3459对应千位369、百位147、十位258、个位369，共81组；某一位上期为0时，该位使用0258。', 'playway'=>[1, 2, 3]],
        ['type'=>50, 'label'=>'按上期号码区间过滤', 'params'=>[], 'desc'=>'根据上期开奖每一位所在的数字区间生成号码池：1-3对应123，4-6对应456，7-9对应789；某一位上期为0时，该位使用0123。例：上期3459筛选千123、百456、十456、个789，共81组。', 'playway'=>[1, 2, 3]],
        ['type'=>self::MATCH_HISTORICAL_POSITIONS, 'label'=>'剔除前x位y期一致的直码', 'params'=>['x'=>'', 'y'=>'100'], 'desc'=>'四定。x 可填 123、124、134、234 中的一组或多组，y 填最近开奖期数（1–10000）。例如 x=123,124,234，y=100，候选号码任一所选组合与最近100期中任一期的对应三位完全相同，就剔除整组四定号码。例：开奖3459，选123位时剔除3458、3459。', 'playway'=>[3]],
        ['type'=>self::EXCLUDE_PREVIOUS_PAIRS, 'label'=>'剔除上期对数及同码三重', 'params'=>[], 'desc'=>'四定，取上期前四位，不限位置。对数为 05、16、27、38、49。例：上期开 3491，含 4 和 9，或 4、9 中任一数字出现至少三次就剔除，如 4936、4491、9943、3444、3999；保留 4411、9900。开出多组对数时分别剔除，没有对数则不过滤。', 'playway'=>[3]],
        ['type'=>self::THREE_INDEFINITE_SINGLE_TRIGGER, 'label'=>'三不定合排名遗漏单期入选', 'params'=>['x'=>'1', 'y'=>'5'], 'desc'=>'仅四定快选/四定导入的正买「正常」或「遗漏倍投」计划。x为遗漏排名1–120，x=0表示任意排名；y为遗漏期数1–1000，以本选项y为准，不叠加表单原遗漏条件。按同彩种前四位任三位之和的个位统计，与三不定合遗漏页相同，包含全天开奖。遗漏必须恰好等于y，下一期只投一次；超过y不追投。排名按遗漏降序、号码升序，不合并并列名次；多个组合达标时只取排序最前一组，不合并扩大号码池。正常计划每次只投一期。遗漏倍投命中后等下次触发用下一档，未中回第一档，最后一档命中后回第一档等待。例：x=1、y=5，236排名第一且遗漏5，下一期投236对应的候选号码；每组三个和值尾数中任意一个命中即中。', 'playway'=>[3]],
        ['type'=>self::RECENT_POSITION_PERMUTATIONS, 'label'=>'剔除x位最近y期全倒', 'params'=>['x'=>'', 'y'=>''],
            'desc'=>'四定。勾选后需填写 x 和 y。x 只指定历史开奖的取数位置，最终候选始终是第 1234 位（千百十个）。从 1–5 中选 1–4 个不重复的位置，多组用逗号分隔；y 为最近 1–10000 期，重复开奖也计入期数。<br>例如 x=2345，y=30，取最近 30 期各期的第 2、3、4、5 位。若其中一期开出 45936，则取 5936，剔除 5936、6395 等全部排列。x=235 取 596，四位中任意三位包含这三个数字就剔除，如 6950。x=2345,135 时任一组匹配即剔除。<br>重复数字按次数匹配，如取到 559，必须有两个 5 和一个 9。位置越少，剔除越多，可能没有剩余号码。', 'playway'=>[3]],
    ];
    public static int $filterType = 0;

    // 旧计划的下标可能已重新排列。只将实际保存的选项绑定到对应的复选框。
    public static function getDynamicTypesForForm(array $saved): array
    {
        $byType = array_column($saved, null, 'type');
        $selected = [];
        foreach (self::DYNAMIC_FILTER_TYPES as $index => $definition) {
            if (isset($byType[$definition['type']])) {
                $selected[$index] = $byType[$definition['type']];
            }
        }
        return $selected;
    }

    /**
     * 动态过滤
     * @param object $plan
     * @return array
     */
    public static function getFilterDynamic2(object $plan, $dynamicTypes=[]): array
    {
        $lottery_type = $plan->lottery_type;
        list($currentKjQiHao, $nextQiHao) = QihaoService::getKjQiHao($lottery_type);
        $playway = $plan->playway;
        $query = Num4Type::find()->select(['code', 'code_type'])->andWhere(['=', 'code_type', $playway+1]);
        $NumTypes = $query->asArray()->all();
        $allCodes = ArrayHelper::getColumn($NumTypes, 'code');
        $hzArr = Json::decode($plan->hz_Arr);
        $dynamicTypes = $dynamicTypes ? :$hzArr['filter_dynamic_types2'];

        $codesArr = $allCodes;
        foreach ($dynamicTypes as $dynamic){
            self::$filterType = $dynamic['type'];
            $filterDesc = self::getFilterDesc(self::$filterType);
            switch ($dynamic['type']){
                case 1: # 两合上1
                    $codes = DynamicType2Service::filter1($plan, $dynamic);
                    break;
                case 2: # 过滤近x天直码
                    $codes = DynamicType2Service::filter2($plan, $dynamic, $filterDesc);
                    break;
                case 3: # x(1234)位近y个码最多上z个
                    $codes = DynamicType2Service::filter3($plan, $dynamic, $filterDesc);
                    break;
                case 4: # 定x位号码y上期上两个则下期至少上1个
                    $codes = DynamicType2Service::filter4($plan, $dynamic, $filterDesc);
                    break;
                case 5: # 过滤1234最近x期开过号码全转
                    $codes = DynamicType2Service::filter5($plan, $dynamic, $filterDesc);
                    break;
                case 6: # 过滤1234前第x期同位置号码(6561)
                case 8: # 过滤1234前第x-y期同位置号码
                    $codes = DynamicType2Service::filter6($plan, $dynamic, $filterDesc);
                    break;
                case 7: # 过滤最近x期开过号码全转
                    $codes = DynamicType2Service::filter7($plan, $dynamic, $filterDesc);
                    break;
                case 9: # 定位x或定位y合分为z
                case 10: # 定位x或定位y合分为z
                case 19: # 定位x或定位y或定位j合分为z
                case 20: # 定位x或定位y或定位j合分为z
                case 25: # 定位x或定位y或定位j合分为z
                case 26: # 定位x或定位y或定位j合分为z
                    $codes = DynamicType2Service::filter9($plan, $dynamic, $filterDesc);
                    break;
                case 11: # x位过滤上上期的y位+上期z位合数
                case 13: # x位过滤上上期的y位+上期z位合数
                    $codes = DynamicType2Service::filter11($plan, $dynamic, $filterDesc);
                    break;
                case 12: # (x位+上期y位)!=(上上期z位+上期h位 合数)
                case 14: # (x位+上期y位)!=(上上期z位+上期h位 合数)
                    $codes = DynamicType2Service::filter12($plan, $dynamic, $filterDesc);
                    break;
                case 15: # 定位x分别排除位置的对数
                    $codes = DynamicType2Service::filter15($plan, $dynamic, $filterDesc);
                    break;
                case 16: # 定位x排除对应位置的合分与对数值合分
                    $codes = DynamicType2Service::filter16($plan, $dynamic, $filterDesc);
                    break;
                case 17: # x位不等于上期y位合分
                case 18: # x位不等于上期y位合分
                    $codes = DynamicType2Service::filter17($plan, $dynamic, $filterDesc);
                    break;
                case 21: # 过滤x个配数单双互排除及该位置号码(四定)
                    $codes = DynamicType2Service::filter19($plan, $dynamic, $filterDesc);
                    break;
                case 22: # x个位置配数单双互排除及该位置号码中奖
                    $codes = DynamicType2Service::filter19($plan, $dynamic, $filterDesc, $direct=1);
                    break;
                case 23: # x位或y位或z位上n配数单双互排及该位置号码则中
                case 28: # x位或y位或z位上n配数大小互排及该位置号码则中
                    $opType = ($dynamic['type']==28) ? 'type_dx' : 'type_ds';
                    $codes = DynamicType2Service::filter20($plan, $dynamic, $filterDesc, $direct=1, $opType);
                    break;
                case 24: # x位或y位或z位上n配数单双互排及该位置号码则不中
                case 29: # x位或y位或z位上n配数大小互排及该位置号码则不中
                    $opType = ($dynamic['type']==29) ? 'type_dx' : 'type_ds';
                    $codes = DynamicType2Service::filter20($plan, $dynamic, $filterDesc, $direct=0, $opType);
                    break;
                case 27: # x位或y位或z位上n配数单双互排及该位置号码则不中
                    $codes = DynamicType2Service::filter21($plan, $dynamic, $filterDesc);
                    break;
                case 30: # 过滤x位最新y期直码
                    try {
                        $codes = DynamicType2Service::filter30($plan, $dynamic, $filterDesc);
                    } catch (\InvalidArgumentException $exception) {
                        try {
                            Tool_Common::log('/dynamic_filter/invalid', 'ERR', '动态过滤位置组合无效，已停止该计划号码生成', [
                                'plan_id' => (int)$plan->id,
                                'lottery_type' => (int)$plan->lottery_type,
                                'filter_type' => 30,
                                'reason' => $exception->getMessage(),
                            ]);
                        } catch (\Throwable $loggingException) {
                            // Invalid plan input must not become a queue-wide failure if logging is unavailable.
                        }
                        return [];
                    }
                    if (!$codes) {
                        return [];
                    }
                    break;
                case 31: # 上期开奖号码对数全倒
                    $codes = DynamicType2Service::filter31($plan, $dynamic, $filterDesc);
                    break;
                case 32: # 相邻两个相加合分有且只有x个相等
                    $codes = DynamicType2Service::filter32($plan, $dynamic, $filterDesc);
                    break;
                case 33: # 相邻两个相加合分至少只有x个相等
                    $codes = DynamicType2Service::filter33($plan, $dynamic, $filterDesc);
                    break;
                case 34: # 过滤上x期的和值
                    $codes = DynamicType2Service::filter34($plan, $dynamic, $filterDesc);
                    break;
                case 35: # 排除同位置最近n个号码复试
                    $codes = DynamicType2Service::filter35($plan, $dynamic, $filterDesc);
                    break;
                case 36: # 指定位置排除期号尾号
                    $codes = DynamicType2Service::filter36($plan, $dynamic, $filterDesc);
                    break;
                case 37: # 指定位置合分不等于上期对应位置合分
                    $codes = DynamicType2Service::filter37($plan, $dynamic, $filterDesc);
                    break;
                case 38: # 动态过滤2
                    $codes = DynamicType2Service::filter38($plan, $dynamic, $filterDesc);
                    break;
                case 39: # 过滤x范围直码
                    $codes = DynamicType2Service::filter39($plan, $dynamic, $filterDesc);
                    break;
                case 40: # 随机x组号码
                    $codes = DynamicType2Service::filter40($plan, $dynamic, $filterDesc);
                    break;
                case 41: # 随机位置号码个数
                    $codes = DynamicType2Service::filter41($plan, $dynamic, $filterDesc);
                    break;
                case 42: # 两数分离
                    $codes = DynamicType2Service::filter42($plan, $dynamic, $filterDesc);
                    break;
                case 43: # 取x位最近n个号码复式（与类型27排除相反）
                    $codes = DynamicType2Service::filter43($plan, $dynamic, $filterDesc);
                    break;
                case 44: # 取x位各取最近y个号码复式（每位独立取码）
                    $codes = DynamicType2Service::filter44($plan, $dynamic, $filterDesc);
                    break;
                case 45: # 上期x位定位合分排除
                    $codes = DynamicType2Service::filter45($plan, $dynamic, $filterDesc);
                    break;
                case 46: # 当前遗漏最大前x个三字复式
                    $codes = DynamicType2Service::filter46($plan, $dynamic, $filterDesc);
                    break;
                case 47: # 各位置最近y个数字，可取或排除
                    $codes = DynamicType2Service::filter47($plan, $dynamic, $filterDesc);
                    break;
                case 48: # 过滤最近x期直码
                    $codes = DynamicType2Service::filter48($plan, $dynamic, $filterDesc);
                    break;
                case 49: # 按上期号码类型过滤
                    $codes = DynamicType2Service::filter49($plan, $dynamic, $filterDesc);
                    break;
                case 50: # 按上期号码区间过滤
                    $codes = DynamicType2Service::filter50($plan, $dynamic, $filterDesc);
                    break;
                case self::RECENT_POSITION_PERMUTATIONS:
                    $codesArr = DynamicType2Service::filterRecentPermutations($plan, (array)($dynamic['params'] ?? []), $codesArr, $currentKjQiHao, $nextQiHao);
                    continue 2;
                case self::MATCH_HISTORICAL_POSITIONS:
                    $codesArr = DynamicType2Service::filterHistoricalPositions($plan, $dynamic['params'], $codesArr, $currentKjQiHao, $nextQiHao);
                    continue 2;
                case self::EXCLUDE_PREVIOUS_PAIRS:
                    $codesArr = DynamicType2Service::filterPreviousPairs($plan, $codesArr, $currentKjQiHao, $nextQiHao);
                    continue 2;
                case self::THREE_INDEFINITE_SINGLE_TRIGGER:
                    $codesArr = \backend\service\plans\ThreeIndefiniteTriggerRuntime::filter($plan, $codesArr, (string)$nextQiHao);
                    continue 2;
            }
            if(empty($codes)){
                $codes = $allCodes;
            }
            $codesArr = array_intersect($codesArr, $codes);
        }
        #p(['counts'=>count($codesArr), 'codesArr'=>$codesArr]);

        return $codesArr;
    }

    public static function hasHistoricalPositionFilter(array $dynamicTypes): bool
    {
        return in_array(self::MATCH_HISTORICAL_POSITIONS, array_column($dynamicTypes, 'type'));
    }

    public static function hasStrictEmptyResultFilter(array $dynamicTypes): bool
    {
        $types = array_map('intval', array_column($dynamicTypes, 'type'));
        return (bool)array_intersect([30, self::MATCH_HISTORICAL_POSITIONS, self::EXCLUDE_PREVIOUS_PAIRS, self::THREE_INDEFINITE_SINGLE_TRIGGER, self::RECENT_POSITION_PERMUTATIONS], $types);
    }

    private static function getFilterDesc($type): array
    {
        foreach (self::DYNAMIC_FILTER_TYPES as $filterDesc) {
            if((int)$filterDesc['type'] === (int)$type){
                return $filterDesc;
            }
        }

        return ['type'=>$type, 'label'=>'', 'params'=>[], 'desc'=>''];
    }

}
