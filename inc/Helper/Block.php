<?php



namespace BP3D\Helper;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Block content helper.
 *
 * Provides utilities for retrieving and rendering Gutenberg block
 * content from posts by ID.
 */
class Block
{
    private static ?self $_instance = null;

    public static function instance(): self
    {
        if (is_null(self::$_instance)) {
            self::$_instance = new self();
        }

        return self::$_instance;
    }

    /**
     * Get the raw post content for a given post ID.
     *
     * @param  int $id  Post ID
     * @return string Post content
     */
    public static function get(int $id): string
    {
        $post = get_post($id);

        return $post ? $post->post_content : '';
    }

    /**
     * The first 3D Viewer block in a post's content, at any depth; other blocks are never returned.
     *
     * @param  int $id  Post ID
     * @return array<string, mixed> Parsed block data, or [] when the post has no 3D Viewer block
     */
    public static function getBlock(int $id): array
    {
        return self::findViewerBlock(parse_blocks(self::get($id)));
    }

    /**
     * @param array<int, array<string, mixed>> $blocks
     * @return array<string, mixed>
     */
    private static function findViewerBlock(array $blocks): array
    {
        foreach ($blocks as $block) {
            if (($block['blockName'] ?? '') === 'b3dviewer/modelviewer') {
                return $block;
            }
            if (!empty($block['innerBlocks']) && is_array($block['innerBlocks'])) {
                $inner = self::findViewerBlock($block['innerBlocks']);
                if ($inner) {
                    return $inner;
                }
            }
        }

        return [];
    }

    /**
     * Render the post's 3D Viewer block (see getBlock()); any other block in the content is never rendered.
     *
     * @param  int $id  Post ID
     * @return string Rendered block HTML
     */
    public function render_block(int $id): string
    {
        $block = self::getBlock($id);

        if (empty($block)) {
            return '';
        }

        return render_block($block);
    }
}