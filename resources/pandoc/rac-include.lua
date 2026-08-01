-- Splices Requirements-as-Code fragments into the SOW at build time
-- (specs/RequirementsAsCode.md §8). Marker syntax, on its own line:
--   <!-- rac:include <path-relative-to-SOW-dir> [shift=N] -->
-- shift=N demotes the included file's headings by N levels so a standalone
-- document nests correctly under an appendix heading.

function RawBlock(el)
  if el.format ~= 'html' then
    return nil
  end

  local path, opts = el.text:match('^<!%-%-%s*rac:include%s+(%S+)%s*(.-)%s*%-%->$')
  if not path then
    return nil
  end

  local f = io.open(path, 'r')
  if not f then
    error('rac-include: cannot open "' .. path ..
      '" — run `bin/console requirements:compliance --junit=var/behat-junit` before building the SOW')
  end
  local content = f:read('*a')
  f:close()

  local blocks = pandoc.read(content, 'markdown').blocks
  local shift = tonumber(opts:match('shift=(%d+)') or '0')
  if shift > 0 then
    blocks = blocks:walk({
      Header = function(h)
        h.level = math.min(h.level + shift, 6)
        return h
      end,
    })
  end

  return blocks
end
