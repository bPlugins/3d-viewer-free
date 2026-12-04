/**
 * Adds the plugin's text domain to __(), _x(), _n() and _nx() calls that have none.
 * Shared code (../bpl-tools) is written without a domain; wp.org needs every string in '3d-viewer'.
 */
const ARGS = { __: 1, _x: 2, _n: 3, _nx: 4 };

module.exports = ({ types: t }, { domain = '3d-viewer' } = {}) => ({
    name: 'bp3d-text-domain',
    visitor: {
        CallExpression(path) {
            const callee = path.node.callee;
            let name = null;
            if (t.isIdentifier(callee)) name = callee.name;
            else if (t.isMemberExpression(callee) && t.isIdentifier(callee.property) && !callee.computed) name = callee.property.name;
            if (!name || !Object.prototype.hasOwnProperty.call(ARGS, name)) return;

            const args = path.node.arguments;
            if (args.length !== ARGS[name] || args.some((a) => t.isSpreadElement(a))) return;
            args.push(t.stringLiteral(domain));
        },
    },
});
