# 表情文件夹（static/emoji）

站点所有表情图片都放在这个文件夹里，聊天输入框和富文本编辑器的表情面板共用同一份数据。

## 文件说明

- `emoji.json`：表情清单，登记了分类、中文名、实际表情字符和图片文件名
- `*.svg`：表情图片（Twemoji 开源表情，36×36 矢量图，任意缩放不糊）

## emoji.json 格式

```json
{
  "source": "Twemoji 14.0.2 (CC-BY 4.0)",
  "categories": [
    {
      "key": "face",
      "name": "笑脸",
      "items": [
        { "file": "1f600.svg", "char": "😀", "name": "微笑" }
      ]
    }
  ]
}
```

- `name`：分类中文名（显示在面板里作为分组标题）
- `items[].name`：表情中文名（鼠标悬停时显示在面板底部，也是按钮的 `title` / `alt`）
- `items[].char`：真实表情字符，点击后写入消息内容（后端按普通文本存储，不依赖图片）
- `items[].file`：本文件夹下的 SVG 文件名

## 新增 / 修改表情

1. 把 SVG 放进本文件夹，例如 `1f970.svg`
2. 在 `emoji.json` 对应分类的 `items` 里加一行：`{ "file": "1f970.svg", "char": "🥰", "name": "被爱" }`
3. 保存即可，聊天面板和编辑器面板会自动读取，无需改代码

## 来源与许可

表情图形来自 [Twemoji](https://github.com/twitter/twemoji) 14.0.2，采用 CC-BY 4.0 许可，详见仓库根目录 `THIRD_PARTY_NOTICES.md`。
